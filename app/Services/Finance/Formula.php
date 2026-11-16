<?php

namespace App\Services\Finance;

use RuntimeException;

/**
 * Works out the simple formulas invoice sheets use: numbers, cells and ranges, + - * /, %,
 * brackets, and SUM, ROUND, ROUNDUP, ROUNDDOWN, MIN, MAX, ABS. Anything else is an error,
 * which the sheet counts as 0 (Excel works it out again when the file opens).
 */
class Formula
{
    private array $tokens = [];

    private int $pos = 0;

    /** @param callable(int $col, int $row): float $cell */
    public function __construct(private string $formula, private $cell) {}

    public function value(): float
    {
        $this->tokens = $this->tokenize(ltrim($this->formula, '='));
        $this->pos = 0;
        $value = $this->expression();
        if ($this->pos !== count($this->tokens)) {
            throw new RuntimeException('Unexpected '.$this->tokens[$this->pos][1]);
        }

        return is_array($value) ? array_sum($value) : $value;
    }

    private function tokenize(string $s): array
    {
        $tokens = [];
        $re = '#\s*(?:(\$?[A-Z]{1,3}\$?\d+(?::\$?[A-Z]{1,3}\$?\d+)?)|(\d+(?:\.\d+)?(?:E[+-]?\d+)?|\.\d+)|([A-Z][A-Z0-9.]*)\s*\(|([-+*/%(),^]))#Ai';
        $offset = 0;
        $len = strlen($s);
        while ($offset < $len) {
            if (trim(substr($s, $offset)) === '') {
                break;
            }
            if (! preg_match($re, $s, $m, 0, $offset)) {
                throw new RuntimeException('Cannot read '.substr($s, $offset));
            }
            $offset += strlen($m[0]);
            if (($m[1] ?? '') !== '') {
                $tokens[] = ['ref', strtoupper(str_replace('$', '', $m[1]))];
            } elseif (($m[2] ?? '') !== '') {
                $tokens[] = ['num', (float) $m[2]];
            } elseif (($m[3] ?? '') !== '') {
                $tokens[] = ['fn', strtoupper($m[3])];
            } else {
                $tokens[] = ['op', $m[4]];
            }
        }

        return $tokens;
    }

    private function peek(): ?array
    {
        return $this->tokens[$this->pos] ?? null;
    }

    private function isOp(string $op): bool
    {
        $t = $this->peek();

        return $t && $t[0] === 'op' && $t[1] === $op;
    }

    private function expect(string $op): void
    {
        if (! $this->isOp($op)) {
            throw new RuntimeException("Expected $op");
        }
        $this->pos++;
    }

    private function expression(): float|array
    {
        $value = $this->term();
        while ($this->isOp('+') || $this->isOp('-')) {
            $op = $this->tokens[$this->pos++][1];
            $right = $this->num($this->term());
            $value = $op === '+' ? $this->num($value) + $right : $this->num($value) - $right;
        }

        return $value;
    }

    private function term(): float|array
    {
        $value = $this->unary();
        while ($this->isOp('*') || $this->isOp('/')) {
            $op = $this->tokens[$this->pos++][1];
            $right = $this->num($this->unary());
            if ($op === '/' && $right == 0) {
                throw new RuntimeException('Division by zero');
            }
            $value = $op === '*' ? $this->num($value) * $right : $this->num($value) / $right;
        }

        return $value;
    }

    private function unary(): float|array
    {
        if ($this->isOp('-')) {
            $this->pos++;

            return -$this->num($this->unary());
        }
        if ($this->isOp('+')) {
            $this->pos++;

            return $this->unary();
        }

        return $this->power();
    }

    private function power(): float|array
    {
        $value = $this->postfix();
        if ($this->isOp('^')) {
            $this->pos++;

            return $this->num($value) ** $this->num($this->unary());
        }

        return $value;
    }

    private function postfix(): float|array
    {
        $value = $this->primary();
        while ($this->isOp('%')) {
            $this->pos++;
            $value = $this->num($value) / 100;
        }

        return $value;
    }

    private function primary(): float|array
    {
        $t = $this->tokens[$this->pos++] ?? throw new RuntimeException('Formula ends too soon');
        if ($t[0] === 'num') {
            return $t[1];
        }
        if ($t[0] === 'ref') {
            return $this->ref($t[1]);
        }
        if ($t[0] === 'op' && $t[1] === '(') {
            $value = $this->expression();
            $this->expect(')');

            return $value;
        }
        if ($t[0] === 'fn') {
            $args = [];
            if (! $this->isOp(')')) {
                do {
                    $args[] = $this->expression();
                } while ($this->isOp(',') && ++$this->pos);
            }
            $this->expect(')');

            return $this->call($t[1], $args);
        }
        throw new RuntimeException('Unexpected '.$t[1]);
    }

    private function ref(string $ref): float|array
    {
        if (! str_contains($ref, ':')) {
            [$c, $r] = Sheet::split($ref);

            return ($this->cell)($c, $r);
        }
        [$a, $b] = explode(':', $ref);
        [$c1, $r1] = Sheet::split($a);
        [$c2, $r2] = Sheet::split($b);
        $values = [];
        for ($r = min($r1, $r2); $r <= max($r1, $r2); $r++) {
            for ($c = min($c1, $c2); $c <= max($c1, $c2); $c++) {
                $values[] = ($this->cell)($c, $r);
            }
        }

        return $values;
    }

    private function call(string $fn, array $args): float
    {
        $all = [];
        foreach ($args as $a) {
            $all = array_merge($all, is_array($a) ? $a : [$a]);
        }
        $n = fn (int $i) => $this->num($args[$i] ?? 0.0);
        $round = function (float $x, int $d, string $mode) {
            $f = 10 ** $d;

            return match ($mode) {
                'up' => ($x < 0 ? -1 : 1) * ceil(round(abs($x) * $f, 8)) / $f,
                'down' => ($x < 0 ? -1 : 1) * floor(round(abs($x) * $f, 8)) / $f,
                default => round($x, $d),
            };
        };

        return match ($fn) {
            'SUM' => array_sum($all),
            'ROUND' => $round($n(0), (int) $n(1), 'half'),
            'ROUNDUP' => $round($n(0), (int) $n(1), 'up'),
            'ROUNDDOWN' => $round($n(0), (int) $n(1), 'down'),
            'MIN' => $all ? min($all) : 0.0,
            'MAX' => $all ? max($all) : 0.0,
            'ABS' => abs($n(0)),
            default => throw new RuntimeException("Unknown function $fn"),
        };
    }

    private function num(float|array $v): float
    {
        return is_array($v) ? (count($v) === 1 ? $v[0] : throw new RuntimeException('A range where a number is needed')) : $v;
    }
}
