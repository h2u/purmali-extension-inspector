<?php

declare(strict_types=1);

namespace Purmali\ExtensionInspector\Code;

use PhpParser\Error;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Purmali\ExtensionInspector\Files\PackageFiles;

/** Finds the package's classes through its PSR-4 `autoload` map and parses them. Nothing is loaded or run. */
final class ClassLocator
{
    /** @var array<string, string> prefix => directory, longest prefix first */
    private array $autoload;

    /** @var array<string, ?LocatedClass> */
    private array $found = [];

    /** @var list<string> */
    private array $errors = [];

    /** Brackets, parentheses and braces open at once; deeper code is refused before parsing, which would exhaust memory. */
    public const MAX_NESTING = 256;

    /** @param array<mixed> $autoload manifest `autoload`: namespace prefix => directory; other entries are ignored */
    public function __construct(private readonly PackageFiles $files, array $autoload)
    {
        $map = [];
        foreach ($autoload as $prefix => $directory) {
            if (is_string($prefix) && is_string($directory)) {
                $map[trim($prefix, '\\').'\\'] = trim($directory, '/');
            }
        }
        uksort($map, fn (string $a, string $b) => strlen($b) <=> strlen($a));
        $this->autoload = $map;
    }

    /**
     * Statements of PHP code with every name resolved to its fully qualified form.
     *
     * @return list<Stmt>
     *
     * @throws Error when the code does not parse or is nested too deeply
     */
    public static function parse(string $code): array
    {
        self::assertShallow($code);
        $stmts = (new ParserFactory)->createForNewestSupportedVersion()->parse($code) ?? [];
        $traverser = new NodeTraverser(new NameResolver);
        /** @var list<Stmt> $resolved */
        $resolved = $traverser->traverse($stmts);

        return $resolved;
    }

    /** @throws Error when brackets, parentheses or braces nest deeper than {@see MAX_NESTING} */
    private static function assertShallow(string $code): void
    {
        $depth = 0;
        foreach (\PhpToken::tokenize($code) as $token) {
            if ($token->text === '(' || $token->text === '[' || $token->text === '{' || $token->id === T_CURLY_OPEN || $token->id === T_DOLLAR_OPEN_CURLY_BRACES) {
                if (++$depth > self::MAX_NESTING) {
                    throw new Error('Code is nested more than '.self::MAX_NESTING.' levels deep');
                }
            } elseif ($token->text === ')' || $token->text === ']' || $token->text === '}') {
                $depth = max(0, $depth - 1);
            }
        }
    }

    public function find(string $class): ?LocatedClass
    {
        $class = ltrim($class, '\\');
        if (! array_key_exists($class, $this->found)) {
            $this->found[$class] = $this->locate($class);
        }

        return $this->found[$class];
    }

    /** Whether the class belongs to the package's autoload namespaces. */
    public function owns(string $class): bool
    {
        return $this->path(ltrim($class, '\\')) !== null;
    }

    /** @return list<string> parse errors, without paths outside the package */
    public function errors(): array
    {
        return $this->errors;
    }

    private function locate(string $class): ?LocatedClass
    {
        $path = $this->path($class);
        $code = $path === null ? null : $this->files->read($path);
        if ($path === null || $code === null) {
            return null;
        }
        try {
            $stmts = self::parse($code);
        } catch (Error $error) {
            $this->errors[] = $path.': '.$error->getMessage();

            return null;
        }
        foreach ((new NodeFinder)->findInstanceOf($stmts, ClassLike::class) as $node) {
            if ($node->namespacedName?->toString() === $class) {
                return new LocatedClass($class, $node, $path);
            }
        }

        return null;
    }

    private function path(string $class): ?string
    {
        foreach ($this->autoload as $prefix => $directory) {
            if (str_starts_with($class, $prefix)) {
                $relative = str_replace('\\', '/', substr($class, strlen($prefix))).'.php';

                return $directory === '' ? $relative : $directory.'/'.$relative;
            }
        }

        return null;
    }
}
