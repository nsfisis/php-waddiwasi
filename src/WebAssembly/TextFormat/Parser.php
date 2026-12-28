<?php

declare(strict_types=1);

namespace Nsfisis\Waddiwasi\WebAssembly\TextFormat;

use Nsfisis\Waddiwasi\WebAssembly\Structure\Instructions\Instr;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Instructions\Instrs\Control\BlockType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Data;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\DataMode;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Elem;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\ElemMode;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Export;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\ExportDesc;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Func;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Global_;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Import;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\ImportDesc;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Local;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Mem;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Module;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Start;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Modules\Table;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\FuncType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\GlobalType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\Limits;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\MemType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\Mut;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\TableType;
use Nsfisis\Waddiwasi\WebAssembly\Structure\Types\ValType;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal\IndexSpace;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal\InstrFactory;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal\Lexer;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal\NumberParser;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal\Token;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal\TokenKind;
use Nsfisis\Waddiwasi\WebAssembly\TextFormat\Internal\TypeUse;
use function array_fill;
use function array_key_last;
use function array_pop;
use function count;
use function ctype_digit;
use function decbin;
use function intdiv;
use function mb_check_encoding;
use function str_starts_with;
use function strlen;
use function substr;

/**
 * Parser of the WebAssembly text format (.wat).
 */
final class Parser
{
    private const int PAGE_SIZE = 64 * 1024;

    /**
     * @var non-empty-list<Token>
     */
    private array $tokens;

    private int $pos = 0;

    /**
     * The last consumed token.
     */
    private Token $lastToken;

    // Index spaces of the module.

    private IndexSpace $typeSpace;

    private IndexSpace $funcSpace;

    private IndexSpace $tableSpace;

    private IndexSpace $memSpace;

    private IndexSpace $globalSpace;

    private IndexSpace $elemSpace;

    private IndexSpace $dataSpace;

    // Local contexts of the function being parsed.

    private IndexSpace $localSpace;

    /**
     * Identifiers of the enclosing labels. The innermost one comes last.
     *
     * @var list<?string>
     */
    private array $labels = [];

    // Components of the module.

    /**
     * @var list<FuncType>
     */
    private array $types = [];

    /**
     * Mapping from function types to the smallest type indices.
     *
     * @var array<string, int>
     */
    private array $typeIndices = [];

    /**
     * @var list<Func>
     */
    private array $funcs = [];

    /**
     * @var list<Table>
     */
    private array $tables = [];

    /**
     * @var list<Mem>
     */
    private array $mems = [];

    /**
     * @var list<Global_>
     */
    private array $globals = [];

    /**
     * @var list<Elem>
     */
    private array $elems = [];

    /**
     * @var list<Data>
     */
    private array $datas = [];

    private ?Start $start = null;

    /**
     * @var list<Import>
     */
    private array $imports = [];

    /**
     * @var list<Export>
     */
    private array $exports = [];

    // The numbers of the entities already parsed, including imported ones.

    private int $funcCount = 0;

    private int $tableCount = 0;

    private int $memCount = 0;

    private int $globalCount = 0;

    /**
     * @param string $source
     *   The content of a .wat file.
     */
    public function __construct(
        private readonly string $source,
    ) {
        $this->tokens = [new Token(TokenKind::Eof, '', 0)];
        $this->lastToken = $this->tokens[0];
        $this->reset();
    }

    /**
     * @throws InvalidTextFormatException
     */
    public function parse(): Module
    {
        $this->tokens = (new Lexer($this->source))->tokenize();
        $this->reset();

        // The toplevel "(module ...)" can be omitted.
        $hasModule = $this->tryOpen('module');
        if ($hasModule) {
            $this->tryId();
        }

        // Identifiers can be referred to before they are defined, so collect
        // all definitions beforehand.
        $begin = $this->pos;
        $this->collectDefinitions();
        $this->pos = $begin;

        while ($this->peek()->kind === TokenKind::LeftParen) {
            $this->parseModuleField();
        }
        if ($hasModule) {
            $this->close();
        }
        if ($this->peek()->kind !== TokenKind::Eof) {
            throw $this->unexpectedToken();
        }

        return new Module(
            $this->types,
            $this->funcs,
            $this->tables,
            $this->mems,
            $this->globals,
            $this->elems,
            $this->datas,
            $this->start,
            $this->imports,
            $this->exports,
        );
    }

    private function reset(): void
    {
        $this->pos = 0;
        $this->typeSpace = new IndexSpace('type');
        $this->funcSpace = new IndexSpace('func');
        $this->tableSpace = new IndexSpace('table');
        $this->memSpace = new IndexSpace('memory');
        $this->globalSpace = new IndexSpace('global');
        $this->elemSpace = new IndexSpace('elem');
        $this->dataSpace = new IndexSpace('data');
        $this->localSpace = new IndexSpace('local');
        $this->labels = [];
        $this->types = [];
        $this->typeIndices = [];
        $this->funcs = [];
        $this->tables = [];
        $this->mems = [];
        $this->globals = [];
        $this->elems = [];
        $this->datas = [];
        $this->start = null;
        $this->imports = [];
        $this->exports = [];
        $this->funcCount = 0;
        $this->tableCount = 0;
        $this->memCount = 0;
        $this->globalCount = 0;
    }

    // Definitions

    /**
     * Collects type definitions and symbolic identifiers.
     */
    private function collectDefinitions(): void
    {
        while ($this->peek()->kind === TokenKind::LeftParen) {
            $begin = $this->pos;
            $this->next();
            $field = $this->next();
            switch ($field->text) {
                case 'type':
                    $this->define($this->typeSpace);
                    $this->addType($this->parseFuncType());
                    break;
                case 'import':
                    $this->parseName();
                    $this->parseName();
                    $this->expect(TokenKind::LeftParen);
                    $kind = $this->next();
                    $space = match ($kind->text) {
                        'func' => $this->funcSpace,
                        'table' => $this->tableSpace,
                        'memory' => $this->memSpace,
                        'global' => $this->globalSpace,
                        default => throw $this->unexpectedToken($kind),
                    };
                    $this->define($space);
                    break;
                case 'func':
                    $this->define($this->funcSpace);
                    break;
                case 'table':
                    $this->define($this->tableSpace);
                    $this->skipInlineExports();
                    if ($this->peekRefType() !== null) {
                        // Inline element segment
                        $this->elemSpace->add(null);
                    }
                    break;
                case 'memory':
                    $this->define($this->memSpace);
                    $this->skipInlineExports();
                    if ($this->isOpening('data')) {
                        // Inline data segment
                        $this->dataSpace->add(null);
                    }
                    break;
                case 'global':
                    $this->define($this->globalSpace);
                    break;
                case 'elem':
                    $this->define($this->elemSpace);
                    break;
                case 'data':
                    $this->define($this->dataSpace);
                    break;
                default:
                    // Unknown fields are reported when they are parsed.
                    break;
            }
            $this->pos = $begin;
            $this->skipParens();
        }
    }

    private function define(IndexSpace $space): void
    {
        $id = $this->tryId();
        if (! $space->add($id)) {
            throw $this->error("duplicate {$space->description} {$id}", $this->lastToken);
        }
    }

    private function skipInlineExports(): void
    {
        while ($this->isOpening('export')) {
            $this->skipParens();
        }
    }

    /**
     * Skips tokens until the parenthesis at the current position is closed.
     */
    private function skipParens(): void
    {
        $begin = $this->pos;
        $depth = 0;
        do {
            $kind = $this->next()->kind;
            if ($kind === TokenKind::LeftParen) {
                $depth++;
            } elseif ($kind === TokenKind::RightParen) {
                $depth--;
            } elseif ($kind === TokenKind::Eof) {
                $this->pos = $begin;
                throw $this->error('unexpected token: unclosed parenthesis');
            }
        } while ($depth > 0);
    }

    private function addType(FuncType $type): int
    {
        $index = count($this->types);
        $this->types[] = $type;
        $this->typeIndices[self::getTypeKey($type)] ??= $index;
        return $index;
    }

    private static function getTypeKey(FuncType $type): string
    {
        $key = '';
        foreach ($type->params as $param) {
            $key .= $param->name . ' ';
        }
        $key .= '->';
        foreach ($type->results as $result) {
            $key .= ' ' . $result->name;
        }
        return $key;
    }

    // Module fields

    private function parseModuleField(): void
    {
        $this->expect(TokenKind::LeftParen);
        $keyword = $this->next();
        if ($keyword->kind !== TokenKind::Atom) {
            throw $this->unexpectedToken($this->lastToken);
        }
        match ($keyword->text) {
            'type' => $this->skipTypeRest(),
            'import' => $this->parseImportRest(),
            'func' => $this->parseFuncRest(),
            'table' => $this->parseTableRest(),
            'memory' => $this->parseMemRest(),
            'global' => $this->parseGlobalRest(),
            'export' => $this->parseExportRest(),
            'start' => $this->parseStartRest(),
            'elem' => $this->parseElemRest(),
            'data' => $this->parseDataRest(),
            default => throw $this->unexpectedToken($this->lastToken),
        };
        $this->close();
    }

    private function skipTypeRest(): void
    {
        // Already added to the module by collectDefinitions().
        $this->tryId();
        $this->parseFuncType();
    }

    private function parseImportRest(): void
    {
        $this->ensureImportIsAllowed();
        $module = $this->parseName();
        $name = $this->parseName();
        $this->expect(TokenKind::LeftParen);
        $keyword = $this->next();
        $this->tryId();
        $desc = match ($keyword->text) {
            'func' => $this->parseFuncImportDesc(),
            'table' => $this->parseTableImportDesc(),
            'memory' => $this->parseMemImportDesc(),
            'global' => $this->parseGlobalImportDesc(),
            default => throw $this->unexpectedToken($this->lastToken),
        };
        $this->close();
        $this->imports[] = new Import($module, $name, $desc);
    }

    /**
     * Parses "(import module name)" if exists.
     *
     * @return ?array{string, string}
     */
    private function tryInlineImport(): ?array
    {
        if (! $this->isOpening('import')) {
            return null;
        }
        $this->ensureImportIsAllowed();
        $this->open('import');
        $module = $this->parseName();
        $name = $this->parseName();
        $this->close();
        return [$module, $name];
    }

    private function ensureImportIsAllowed(): void
    {
        $kind = match (true) {
            $this->funcs !== [] => 'function',
            $this->tables !== [] => 'table',
            $this->mems !== [] => 'memory',
            $this->globals !== [] => 'global',
            default => null,
        };
        if ($kind !== null) {
            throw $this->error("import after {$kind}");
        }
    }

    private function parseFuncImportDesc(): ImportDesc
    {
        $this->funcCount++;
        // Identifiers of the parameters are not used, but must be unique.
        $typeUse = $this->parseTypeUse();
        $this->enterFunc($typeUse);
        return ImportDesc::Func($typeUse->type);
    }

    private function parseTableImportDesc(): ImportDesc
    {
        $this->tableCount++;
        return ImportDesc::Table($this->parseTableType());
    }

    private function parseMemImportDesc(): ImportDesc
    {
        $this->memCount++;
        return ImportDesc::Mem($this->parseMemType());
    }

    private function parseGlobalImportDesc(): ImportDesc
    {
        $this->globalCount++;
        return ImportDesc::Global($this->parseGlobalType());
    }

    private function parseInlineExports(ExportDesc $desc): void
    {
        while ($this->tryOpen('export')) {
            $this->exports[] = new Export($this->parseName(), $desc);
            $this->close();
        }
    }

    private function parseFuncRest(): void
    {
        $this->tryId();
        $this->parseInlineExports(ExportDesc::Func($this->funcCount));
        $import = $this->tryInlineImport();
        if ($import !== null) {
            $this->imports[] = new Import($import[0], $import[1], $this->parseFuncImportDesc());
            return;
        }

        $this->funcCount++;
        $typeUse = $this->parseTypeUse();
        $this->enterFunc($typeUse);
        $locals = [];
        while ($this->tryOpen('local')) {
            $idToken = $this->peek();
            $id = $this->tryId();
            if ($id !== null) {
                if ($typeUse->paramIds === null) {
                    // The index of the local variable cannot be determined.
                    throw $this->error('unknown type', $this->lastToken);
                }
                $this->addLocal($id, $idToken);
                $locals[] = new Local($this->parseValType());
            } else {
                foreach ($this->parseValTypes() as $type) {
                    $this->localSpace->add(null);
                    $locals[] = new Local($type);
                }
            }
            $this->close();
        }
        $body = $this->parseInstrs();
        $this->localSpace = new IndexSpace('local');
        $this->funcs[] = new Func($typeUse->type, $locals, $body);
    }

    private function enterFunc(TypeUse $typeUse): void
    {
        $this->localSpace = new IndexSpace('local');
        foreach ($typeUse->paramIds ?? [] as $id) {
            $this->addLocal($id, $this->peek());
        }
    }

    private function addLocal(?string $id, Token $token): void
    {
        if (! $this->localSpace->add($id)) {
            throw $this->error("duplicate local {$id}", $token);
        }
    }

    private function parseTableRest(): void
    {
        $this->tryId();
        $this->parseInlineExports(ExportDesc::Table($this->tableCount));
        $import = $this->tryInlineImport();
        if ($import !== null) {
            $this->imports[] = new Import($import[0], $import[1], $this->parseTableImportDesc());
            return;
        }

        $index = $this->tableCount++;
        $refType = $this->peekRefType();
        if ($refType === null) {
            $this->tables[] = new Table($this->parseTableType());
            return;
        }

        // Inline element segment
        $this->next();
        $this->open('elem');
        $init = $this->peek()->kind === TokenKind::LeftParen
            ? $this->parseElemExprs()
            : $this->parseFuncIndicesAsExprs();
        $this->close();
        $this->tables[] = new Table(new TableType(new Limits(count($init), count($init)), $refType));
        $this->elems[] = new Elem($refType, $init, ElemMode::Active($index, [Instr::I32Const(0)]));
    }

    private function parseMemRest(): void
    {
        $this->tryId();
        $this->parseInlineExports(ExportDesc::Mem($this->memCount));
        $import = $this->tryInlineImport();
        if ($import !== null) {
            $this->imports[] = new Import($import[0], $import[1], $this->parseMemImportDesc());
            return;
        }

        $index = $this->memCount++;
        if (! $this->tryOpen('data')) {
            $this->mems[] = new Mem($this->parseMemType());
            return;
        }

        // Inline data segment
        $init = $this->parseDataString();
        $this->close();
        $pages = intdiv(strlen($init) + self::PAGE_SIZE - 1, self::PAGE_SIZE);
        $this->mems[] = new Mem(new MemType(new Limits($pages, $pages)));
        $this->datas[] = new Data($init, DataMode::Active($index, [Instr::I32Const(0)]));
    }

    private function parseGlobalRest(): void
    {
        $this->tryId();
        $this->parseInlineExports(ExportDesc::Global($this->globalCount));
        $import = $this->tryInlineImport();
        if ($import !== null) {
            $this->imports[] = new Import($import[0], $import[1], $this->parseGlobalImportDesc());
            return;
        }

        $this->globalCount++;
        $type = $this->parseGlobalType();
        $this->globals[] = new Global_($type, $this->parseInstrs());
    }

    private function parseExportRest(): void
    {
        $name = $this->parseName();
        $this->expect(TokenKind::LeftParen);
        $desc = match ($this->next()->text) {
            'func' => ExportDesc::Func($this->parseIndex($this->funcSpace)),
            'table' => ExportDesc::Table($this->parseIndex($this->tableSpace)),
            'memory' => ExportDesc::Mem($this->parseIndex($this->memSpace)),
            'global' => ExportDesc::Global($this->parseIndex($this->globalSpace)),
            default => throw $this->unexpectedToken($this->lastToken),
        };
        $this->close();
        $this->exports[] = new Export($name, $desc);
    }

    private function parseStartRest(): void
    {
        if ($this->start !== null) {
            throw $this->error('multiple start sections', $this->lastToken);
        }
        $this->start = new Start($this->parseIndex($this->funcSpace));
    }

    private function parseElemRest(): void
    {
        $this->tryId();
        $allowsBareIndices = false;
        if ($this->peek()->isAtom('declare')) {
            $this->next();
            $mode = ElemMode::Declarative();
        } elseif ($this->peek()->kind === TokenKind::LeftParen) {
            $table = 0;
            if ($this->tryOpen('table')) {
                $table = $this->parseIndex($this->tableSpace);
                $this->close();
            } else {
                $allowsBareIndices = true;
            }
            $mode = ElemMode::Active($table, $this->parseSingleOrWrappedExpr('offset'));
        } else {
            $mode = ElemMode::Passive();
        }

        $refType = $this->peekRefType();
        if ($refType !== null) {
            $this->next();
            $init = $this->parseElemExprs();
        } else {
            if ($this->peek()->isAtom('func')) {
                $this->next();
            } elseif (! $allowsBareIndices) {
                throw $this->unexpectedToken();
            }
            $refType = ValType::FuncRef;
            $init = $this->parseFuncIndicesAsExprs();
        }
        $this->elems[] = new Elem($refType, $init, $mode);
    }

    /**
     * @return list<list<Instr>>
     */
    private function parseElemExprs(): array
    {
        $exprs = [];
        while ($this->peek()->kind === TokenKind::LeftParen) {
            $exprs[] = $this->parseSingleOrWrappedExpr('item');
        }
        return $exprs;
    }

    /**
     * @return list<list<Instr>>
     */
    private function parseFuncIndicesAsExprs(): array
    {
        $exprs = [];
        while ($this->isIndex()) {
            $exprs[] = [Instr::RefFunc($this->parseIndex($this->funcSpace))];
        }
        return $exprs;
    }

    private function parseDataRest(): void
    {
        $this->tryId();
        if ($this->peek()->kind === TokenKind::LeftParen) {
            $mem = 0;
            if ($this->tryOpen('memory')) {
                $mem = $this->parseIndex($this->memSpace);
                $this->close();
            }
            $mode = DataMode::Active($mem, $this->parseSingleOrWrappedExpr('offset'));
        } else {
            $mode = DataMode::Passive();
        }
        $this->datas[] = new Data($this->parseDataString(), $mode);
    }

    private function parseDataString(): string
    {
        $data = '';
        while ($this->peek()->kind === TokenKind::String) {
            $data .= $this->next()->text;
        }
        return $data;
    }

    /**
     * Parses "($wrapper instr*)", or a folded instruction as its abbreviation.
     *
     * @return list<Instr>
     */
    private function parseSingleOrWrappedExpr(string $wrapper): array
    {
        if ($this->tryOpen($wrapper)) {
            $expr = $this->parseInstrs();
            $this->close();
            return $expr;
        }
        $expr = [];
        $this->parseFoldedInstr($expr);
        return $expr;
    }

    // Types

    private function parseFuncType(): FuncType
    {
        $this->open('func');
        [$params] = $this->parseParams();
        $results = $this->parseResults();
        $this->close();
        return new FuncType($params, $results);
    }

    /**
     * @return array{list<ValType>, list<?string>}
     *   Types and identifiers of the parameters.
     */
    private function parseParams(): array
    {
        $types = [];
        $ids = [];
        while ($this->tryOpen('param')) {
            $id = $this->tryId();
            if ($id !== null) {
                $types[] = $this->parseValType();
                $ids[] = $id;
            } else {
                foreach ($this->parseValTypes() as $type) {
                    $types[] = $type;
                    $ids[] = null;
                }
            }
            $this->close();
        }
        return [$types, $ids];
    }

    /**
     * @return list<ValType>
     */
    private function parseResults(): array
    {
        $types = [];
        while ($this->tryOpen('result')) {
            foreach ($this->parseValTypes() as $type) {
                $types[] = $type;
            }
            $this->close();
        }
        return $types;
    }

    private function parseTypeUse(): TypeUse
    {
        $type = $this->tryTypeRef();
        [$params, $ids] = $this->parseParams();
        return $this->resolveTypeUse($type, new FuncType($params, $this->parseResults()), $ids);
    }

    /**
     * Parses a type use that cannot bind identifiers.
     */
    private function parseAnonymousTypeUse(): int
    {
        $type = $this->tryTypeRef();
        $inlineType = $this->parseAnonymousInlineFuncType();
        return $this->resolveTypeUse($type, $inlineType, [])->type;
    }

    private function parseAnonymousInlineFuncType(): FuncType
    {
        $begin = $this->pos;
        [$params, $ids] = $this->parseParams();
        foreach ($ids as $id) {
            if ($id !== null) {
                $this->pos = $begin;
                throw $this->error('unexpected token: parameters cannot be named here');
            }
        }
        return new FuncType($params, $this->parseResults());
    }

    /**
     * Parses "(type typeidx)" if exists.
     */
    private function tryTypeRef(): ?int
    {
        if (! $this->tryOpen('type')) {
            return null;
        }
        $type = $this->parseIndex($this->typeSpace);
        $this->close();
        return $type;
    }

    /**
     * @param list<?string> $paramIds
     */
    private function resolveTypeUse(?int $type, FuncType $inlineType, array $paramIds): TypeUse
    {
        if ($type === null) {
            $type = $this->typeIndices[self::getTypeKey($inlineType)] ?? $this->addType($inlineType);
            return new TypeUse($type, $paramIds);
        }

        $referredType = $this->types[$type] ?? null;
        if ($inlineType->params === [] && $inlineType->results === []) {
            // An unknown type index is not a syntax error in this case. It is
            // to be reported by the validator.
            return new TypeUse($type, $referredType === null ? null : array_fill(0, count($referredType->params), null));
        }
        if ($referredType === null) {
            throw $this->error('unknown type');
        }
        if (! $referredType->equals($inlineType)) {
            throw $this->error('inline function type does not match the referred type');
        }
        return new TypeUse($type, $paramIds);
    }

    private function parseBlockType(): BlockType
    {
        $type = $this->tryTypeRef();
        $inlineType = $this->parseAnonymousInlineFuncType();
        if ($type === null && $inlineType->params === [] && count($inlineType->results) <= 1) {
            return BlockType::ValType($inlineType->results[0] ?? null);
        }
        return BlockType::TypeIdx($this->resolveTypeUse($type, $inlineType, [])->type);
    }

    private function parseValType(): ValType
    {
        $type = $this->tryValType();
        if ($type === null) {
            throw $this->unexpectedToken();
        }
        return $type;
    }

    /**
     * @return list<ValType>
     */
    private function parseValTypes(): array
    {
        $types = [];
        while (($type = $this->tryValType()) !== null) {
            $types[] = $type;
        }
        return $types;
    }

    private function tryValType(): ?ValType
    {
        $token = $this->peek();
        if ($token->kind !== TokenKind::Atom) {
            return null;
        }
        $type = match ($token->text) {
            'i32' => ValType::I32,
            'i64' => ValType::I64,
            'f32' => ValType::F32,
            'f64' => ValType::F64,
            'v128' => ValType::V128,
            'funcref' => ValType::FuncRef,
            'externref' => ValType::ExternRef,
            default => null,
        };
        if ($type !== null) {
            $this->next();
        }
        return $type;
    }

    /**
     * @return ValType::FuncRef|ValType::ExternRef|null
     */
    private function peekRefType(): ?ValType
    {
        $token = $this->peek();
        return match (true) {
            $token->isAtom('funcref') => ValType::FuncRef,
            $token->isAtom('externref') => ValType::ExternRef,
            default => null,
        };
    }

    private function parseTableType(): TableType
    {
        $limits = $this->parseLimits();
        $refType = $this->peekRefType();
        if ($refType === null) {
            throw $this->unexpectedToken();
        }
        $this->next();
        return new TableType($limits, $refType);
    }

    private function parseMemType(): MemType
    {
        return new MemType($this->parseLimits());
    }

    private function parseLimits(): Limits
    {
        $min = $this->parseU32();
        $max = $this->isNumber() ? $this->parseU32() : null;
        return new Limits($min, $max);
    }

    private function parseGlobalType(): GlobalType
    {
        if ($this->tryOpen('mut')) {
            $type = $this->parseValType();
            $this->close();
            return new GlobalType(Mut::Var, $type);
        }
        return new GlobalType(Mut::Const, $this->parseValType());
    }

    // Instructions

    /**
     * Parses instructions as many as possible.
     *
     * @return list<Instr>
     */
    private function parseInstrs(): array
    {
        $instrs = [];
        while (true) {
            $token = $this->peek();
            if ($token->kind === TokenKind::LeftParen) {
                $this->parseFoldedInstr($instrs);
            } elseif ($token->kind === TokenKind::Atom && $token->text !== 'end' && $token->text !== 'else') {
                $instrs[] = $this->parseUnfoldedInstr();
            } else {
                return $instrs;
            }
        }
    }

    private function parseUnfoldedInstr(): Instr
    {
        switch ($this->peek()->text) {
            case 'block':
            case 'loop':
                $keyword = $this->next()->text;
                $label = $this->tryId();
                $type = $this->parseBlockType();
                $body = $this->parseLabeledInstrs($label);
                $this->parseDelimiter('end', $label);
                return $keyword === 'block' ? Instr::Block($type, $body) : Instr::Loop($type, $body);
            case 'if':
                $this->next();
                $label = $this->tryId();
                $type = $this->parseBlockType();
                $thenBody = $this->parseLabeledInstrs($label);
                $elseBody = [];
                if ($this->peek()->isAtom('else')) {
                    $this->parseDelimiter('else', $label);
                    $elseBody = $this->parseLabeledInstrs($label);
                }
                $this->parseDelimiter('end', $label);
                return Instr::If_($type, $thenBody, $elseBody);
            default:
                return $this->parsePlainInstr();
        }
    }

    /**
     * Parses a folded instruction and appends the result to $instrs.
     *
     * @param list<Instr> $instrs
     * @param-out list<Instr> $instrs
     */
    private function parseFoldedInstr(array &$instrs): void
    {
        $this->expect(TokenKind::LeftParen);
        $token = $this->peek();
        if ($token->kind !== TokenKind::Atom) {
            throw $this->unexpectedToken();
        }
        switch ($token->text) {
            case 'block':
            case 'loop':
                $this->next();
                $label = $this->tryId();
                $type = $this->parseBlockType();
                $body = $this->parseLabeledInstrs($label);
                $instrs[] = $token->text === 'block' ? Instr::Block($type, $body) : Instr::Loop($type, $body);
                break;
            case 'if':
                $this->next();
                $label = $this->tryId();
                $type = $this->parseBlockType();
                // The label is not visible from the condition.
                while ($this->peek()->kind === TokenKind::LeftParen && ! $this->isOpening('then')) {
                    $this->parseFoldedInstr($instrs);
                }
                $this->open('then');
                $thenBody = $this->parseLabeledInstrs($label);
                $this->close();
                $elseBody = [];
                if ($this->tryOpen('else')) {
                    $elseBody = $this->parseLabeledInstrs($label);
                    $this->close();
                }
                $instrs[] = Instr::If_($type, $thenBody, $elseBody);
                break;
            default:
                $instr = $this->parsePlainInstr();
                while ($this->peek()->kind === TokenKind::LeftParen) {
                    $this->parseFoldedInstr($instrs);
                }
                $instrs[] = $instr;
                break;
        }
        $this->close();
    }

    /**
     * @return list<Instr>
     */
    private function parseLabeledInstrs(?string $label): array
    {
        $this->labels[] = $label;
        $instrs = $this->parseInstrs();
        array_pop($this->labels);
        return $instrs;
    }

    private function parseDelimiter(string $keyword, ?string $label): void
    {
        if (! $this->peek()->isAtom($keyword)) {
            throw $this->unexpectedToken();
        }
        $this->next();
        $id = $this->tryId();
        if ($id !== null && $id !== $label) {
            throw $this->error("mismatching label {$id}", $this->lastToken);
        }
    }

    private function parsePlainInstr(): Instr
    {
        $token = $this->next();
        $name = $token->text;

        $naturalAlign = InstrFactory::getNaturalAlignment($name);
        if ($naturalAlign !== null) {
            $offset = $this->tryMemArg('offset=') ?? 0;
            $align = $this->parseAlign() ?? $naturalAlign;
            $instr = InstrFactory::createWithMemArg($name, $offset, $align);
        } else {
            $instr = InstrFactory::createWithoutImmediates($name) ?? match ($name) {
                'i32.const' => Instr::I32Const($this->parseNumber(NumberParser::parseI32(...))),
                'i64.const' => Instr::I64Const($this->parseNumber(NumberParser::parseI64(...))),
                'f32.const' => Instr::F32Const($this->parseNumber(NumberParser::parseF32(...))),
                'f64.const' => Instr::F64Const($this->parseNumber(NumberParser::parseF64(...))),
                'local.get' => Instr::LocalGet($this->parseIndex($this->localSpace)),
                'local.set' => Instr::LocalSet($this->parseIndex($this->localSpace)),
                'local.tee' => Instr::LocalTee($this->parseIndex($this->localSpace)),
                'global.get' => Instr::GlobalGet($this->parseIndex($this->globalSpace)),
                'global.set' => Instr::GlobalSet($this->parseIndex($this->globalSpace)),
                'br' => Instr::Br($this->parseLabelIndex()),
                'br_if' => Instr::BrIf($this->parseLabelIndex()),
                'br_table' => $this->parseBrTableRest(),
                'call' => Instr::Call($this->parseIndex($this->funcSpace)),
                'call_indirect' => Instr::CallIndirect($this->tryIndex($this->tableSpace) ?? 0, $this->parseAnonymousTypeUse()),
                'select' => Instr::Select($this->parseResults()),
                'ref.null' => Instr::RefNull($this->parseHeapType()),
                'ref.func' => Instr::RefFunc($this->parseIndex($this->funcSpace)),
                'table.get' => Instr::TableGet($this->tryIndex($this->tableSpace) ?? 0),
                'table.set' => Instr::TableSet($this->tryIndex($this->tableSpace) ?? 0),
                'table.size' => Instr::TableSize($this->tryIndex($this->tableSpace) ?? 0),
                'table.grow' => Instr::TableGrow($this->tryIndex($this->tableSpace) ?? 0),
                'table.fill' => Instr::TableFill($this->tryIndex($this->tableSpace) ?? 0),
                'table.copy' => $this->parseTableCopyRest(),
                'table.init' => $this->parseTableInitRest(),
                'elem.drop' => Instr::ElemDrop($this->parseIndex($this->elemSpace)),
                'memory.init' => Instr::MemoryInit($this->parseIndex($this->dataSpace)),
                'data.drop' => Instr::DataDrop($this->parseIndex($this->dataSpace)),
                default => null,
            };
        }
        if ($instr === null) {
            throw $this->error("unknown operator {$name}", $token);
        }
        return $instr;
    }

    private function parseBrTableRest(): Instr
    {
        $labels = [];
        do {
            $labels[] = $this->parseLabelIndex();
        } while ($this->isIndex());
        $default = array_pop($labels);
        return Instr::BrTable($labels, $default);
    }

    private function parseTableCopyRest(): Instr
    {
        if (! $this->isIndex()) {
            return Instr::TableCopy(0, 0);
        }
        $to = $this->parseIndex($this->tableSpace);
        $from = $this->parseIndex($this->tableSpace);
        return Instr::TableCopy($to, $from);
    }

    private function parseTableInitRest(): Instr
    {
        // The table index can be omitted, but it precedes the element index.
        $begin = $this->pos;
        $this->next();
        $hasTable = $this->isIndex();
        $this->pos = $begin;
        $table = $hasTable ? $this->parseIndex($this->tableSpace) : 0;
        return Instr::TableInit($table, $this->parseIndex($this->elemSpace));
    }

    /**
     * @return ValType::FuncRef|ValType::ExternRef
     */
    private function parseHeapType(): ValType
    {
        $token = $this->next();
        return match (true) {
            $token->isAtom('func') => ValType::FuncRef,
            $token->isAtom('extern') => ValType::ExternRef,
            default => throw $this->unexpectedToken($this->lastToken),
        };
    }

    /**
     * @return ?U32
     */
    private function tryMemArg(string $prefix): ?int
    {
        $token = $this->peek();
        if ($token->kind !== TokenKind::Atom || ! str_starts_with($token->text, $prefix)) {
            return null;
        }
        return $this->parseNumber(fn (string $s) => NumberParser::parseU32(substr($s, strlen($prefix))));
    }

    /**
     * @return ?U32
     *   The exponent of the alignment.
     */
    private function parseAlign(): ?int
    {
        $align = $this->tryMemArg('align=');
        if ($align === null) {
            return null;
        }
        if ($align === 0 || ($align & ($align - 1)) !== 0) {
            throw $this->error('alignment must be a power of two', $this->lastToken);
        }
        return strlen(decbin($align)) - 1;
    }

    // Indices

    private function parseIndex(IndexSpace $space): int
    {
        if ($this->peek()->kind !== TokenKind::Id) {
            return $this->parseU32();
        }
        $id = $this->next()->text;
        return $space->find($id) ?? throw $this->error("unknown {$space->description} {$id}", $this->lastToken);
    }

    private function tryIndex(IndexSpace $space): ?int
    {
        return $this->isIndex() ? $this->parseIndex($space) : null;
    }

    private function parseLabelIndex(): int
    {
        if ($this->peek()->kind !== TokenKind::Id) {
            return $this->parseU32();
        }
        $id = $this->next()->text;
        $innermost = array_key_last($this->labels) ?? -1;
        for ($i = $innermost; $i >= 0; $i--) {
            if ($this->labels[$i] === $id) {
                return $innermost - $i;
            }
        }
        throw $this->error("unknown label {$id}", $this->lastToken);
    }

    private function isIndex(): bool
    {
        return $this->peek()->kind === TokenKind::Id || $this->isNumber();
    }

    private function isNumber(): bool
    {
        $token = $this->peek();
        return $token->kind === TokenKind::Atom && ctype_digit($token->text[0]);
    }

    // Tokens

    /**
     * @return U32
     */
    private function parseU32(): int
    {
        return $this->parseNumber(NumberParser::parseU32(...));
    }

    /**
     * @template T of int|float
     * @param callable(string): T $parser
     * @return T
     */
    private function parseNumber(callable $parser): int|float
    {
        $token = $this->next();
        if ($token->kind !== TokenKind::Atom) {
            throw $this->unexpectedToken($this->lastToken);
        }
        try {
            return $parser($token->text);
        } catch (InvalidTextFormatException $e) {
            throw $this->error($e->getMessage(), $this->lastToken);
        }
    }

    /**
     * @return Name
     */
    private function parseName(): string
    {
        $name = $this->expect(TokenKind::String)->text;
        if (! mb_check_encoding($name, 'UTF-8')) {
            throw $this->error('malformed UTF-8 encoding', $this->lastToken);
        }
        return $name;
    }

    private function tryId(): ?string
    {
        return $this->peek()->kind === TokenKind::Id ? $this->next()->text : null;
    }

    /**
     * Returns whether the next tokens are "(" and $keyword.
     */
    private function isOpening(string $keyword): bool
    {
        return $this->peek()->kind === TokenKind::LeftParen
            && $this->tokens[$this->pos + 1]->isAtom($keyword);
    }

    /**
     * Consumes "(" and $keyword if they are the next tokens.
     *
     * @phpstan-impure
     */
    private function tryOpen(string $keyword): bool
    {
        if (! $this->isOpening($keyword)) {
            return false;
        }
        $this->pos += 2;
        return true;
    }

    private function open(string $keyword): void
    {
        if (! $this->tryOpen($keyword)) {
            throw $this->unexpectedToken();
        }
    }

    private function close(): void
    {
        $this->expect(TokenKind::RightParen);
    }

    private function peek(): Token
    {
        return $this->tokens[$this->pos];
    }

    /**
     * @phpstan-impure
     */
    private function next(): Token
    {
        $token = $this->tokens[$this->pos];
        $this->lastToken = $token;
        // Stay at the last token, that is, Eof.
        if ($token->kind !== TokenKind::Eof) {
            $this->pos++;
        }
        return $token;
    }

    private function expect(TokenKind $kind): Token
    {
        if ($this->peek()->kind !== $kind) {
            throw $this->unexpectedToken();
        }
        return $this->next();
    }

    /**
     * @param ?Token $token
     *   The token that caused the error. Defaults to the next token.
     */
    private function unexpectedToken(?Token $token = null): InvalidTextFormatException
    {
        $token ??= $this->peek();
        $description = $token->kind === TokenKind::Eof ? 'end of input' : "'{$token->text}'";
        return $this->error("unexpected token {$description}", $token);
    }

    /**
     * @param ?Token $token
     *   The token that caused the error. Defaults to the next token.
     */
    private function error(string $message, ?Token $token = null): InvalidTextFormatException
    {
        $token ??= $this->peek();
        return Lexer::createException($this->source, $token->offset, $message);
    }
}
