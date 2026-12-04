<?php
declare(strict_types=1);

// Temporary preparation tool: preserve literal values and non-whitespace tokens.
function tokenOffsets(string $s): array
{
    $out = [];
    $p = 0;
    foreach (token_get_all($s) as $t) {
        $id = is_array($t) ? $t[0] : 0;
        $v = is_array($t) ? $t[1] : $t;
        $out[] = [$id, $v, $p];
        $p += strlen($v);
    }
    return $out;
}
function indentation(string $s, int $p): string
{
    $start = strrpos(substr($s, 0, $p), "\n");
    $start = $start === false ? 0 : $start + 1;
    preg_match('/^[ \t]*/', substr($s, $start), $m);
    return str_replace("\t", '    ', $m[0]);
}
function literal(string $v): string
{
    if (!preg_match('/[\x00-\x1f\x7f]/', $v)) {
        return var_export($v, true);
    }
    return '"' . addcslashes($v, "\\\"\$\0..\37\177") . '"';
}
function splitLiteral(string $v, int $budget): array
{
    $pieces = [];
    // Keep SQL words, escape characters and UTF-8 codepoints intact.
    $words = preg_split('/(?<=\s)/u', $v, -1, PREG_SPLIT_NO_EMPTY);
    if ($words === false) return [];
    $chunk = '';
    foreach ($words as $w) {
        if ($chunk !== '' && strlen(literal($chunk . $w)) > $budget) {
            $pieces[] = $chunk;
            $chunk = '';
        }
        if (strlen(literal($w)) > $budget) {
            $chars = preg_split('//u', $w, -1, PREG_SPLIT_NO_EMPTY);
            if ($chars === false) return [];
            foreach ($chars as $ch) {
                if ($chunk !== '' && strlen(literal($chunk . $ch)) > $budget) {
                    $pieces[] = $chunk;
                    $chunk = '';
                }
                $chunk .= $ch;
            }
        } else {
            $chunk .= $w;
        }
    }
    if ($chunk !== '') $pieces[] = $chunk;
    return $pieces;
}
function formatLiterals(string $s): string
{
    $edits = [];
    foreach (tokenOffsets($s) as [$id, $v, $p]) {
        if ($id !== T_CONSTANT_ENCAPSED_STRING) continue;
        $lines = explode("\n", $v);
        $before = strrpos(substr($s, 0, $p), "\n");
        $firstColumn = $p - ($before === false ? 0 : $before + 1);
        $max = max(array_map('strlen', $lines));
        $base = indentation($s, $p);
        $budget = max(28, 108 - strlen($base) - 8);
        // Only transform genuinely long literal tokens, not small string keys.
        if ($max <= $budget || ($max < 120 && $firstColumn + strlen($lines[0]) <= 116)) continue;
        if (!in_array($v[0], ["'", '"'], true)) continue;
        // A single PHP literal token is non-interpolated; evaluation yields only its value.
        $value = eval('return ' . $v . ';');
        if (!is_string($value) || $value === '') continue;
        $parts = splitLiteral($value, $budget);
        if (count($parts) < 2) continue;
        $indent = $base . '    ';
        $expressions = array_map('literal', $parts);
        $replacement = "(\n" . $indent . implode("\n" . $indent . '. ', $expressions) . "\n" . $base . ')';
        if (eval('return ' . $replacement . ';') !== $value) {
            throw new RuntimeException('Literal changed');
        }
        $edits[] = [$p, strlen($v), $replacement];
    }
    foreach (array_reverse($edits) as [$p, $len, $replacement]) {
        $s = substr_replace($s, $replacement, $p, $len);
    }
    return $s;
}
function significant(string $s): array
{
    $result = [];
    foreach (token_get_all($s) as $t) {
        if (is_array($t) && in_array($t[0], [T_WHITESPACE], true)) continue;
        $result[] = is_array($t) ? [$t[0], $t[1]] : $t;
    }
    return $result;
}
function wrapCode(string $s): string
{
    $breaks = [];
    $tokens = tokenOffsets($s);
    $insideString = false;
    foreach ($tokens as $i => [$id, $v, $p]) {
        if ($id === T_START_HEREDOC || ($id === 0 && $v === '"')) {
            $insideString = !$insideString;
            continue;
        }
        if ($id === T_END_HEREDOC) {
            $insideString = false;
            continue;
        }
        if ($insideString) continue;
        if ($id === T_WHITESPACE && !str_contains($v, "\n")) {
            $prev = $tokens[$i - 1][1] ?? '';
            $next = $tokens[$i + 1][1] ?? '';
            $score = in_array($prev, [',', ';'], true) ? 5 :
                (in_array($next, ['&&','||','??','.', '?', ':'], true) ? 4 :
                (in_array($prev, ['=', '=>', '(', '['], true) ? 3 : 1));
            $breaks[] = [$p, strlen($v), $score];
        } elseif ($id === 0 && in_array($v, [',', ';', '(', '['], true)) {
            if (($tokens[$i + 1][0] ?? null) !== T_WHITESPACE) {
                $breaks[] = [$p + strlen($v), 0, $v === ',' || $v === ';' ? 5 : 3];
            }
        }
    }
    $lines = explode("\n", $s);
    $off = 0;
    $bi = 0;
    $out = [];
    foreach ($lines as $line) {
        $len = strlen($line);
        $end = $off + $len;
        $choices = [];
        while ($bi < count($breaks) && $breaks[$bi][0] <= $end) {
            [$pos, $skip, $score] = $breaks[$bi++];
            if ($pos > $off && $pos + $skip < $end) {
                $choices[] = [$pos - $off, $skip, $score];
            }
        }
        if ($len <= 120 || !$choices) {
            $out[] = $line;
        } else {
            preg_match('/^[ \t]*/', $line, $m);
            $base = $m[0];
            $indent = $base . '    ';
            $start = 0;
            $prefix = '';
            $pieces = [];
            while (strlen($prefix) + $len - $start > 120) {
                $limit = $start + 116 - strlen($prefix);
                $eligible = array_values(array_filter($choices, static fn($b) =>
                    $b[0] > $start + 18 && $b[0] <= $limit && $b[0] > strlen($base)
                ));
                if (!$eligible) break;
                // Prefer commas and operators near the desired width, then other token boundaries.
                usort($eligible, static fn($a, $b) =>
                    (($b[0] + $b[2] * 7) <=> ($a[0] + $a[2] * 7))
                );
                [$pos, $skip] = $eligible[0];
                $pieces[] = $prefix . substr($line, $start, $pos - $start);
                $start = $pos + $skip;
                $prefix = $indent;
            }
            $pieces[] = $prefix . substr($line, $start);
            $out[] = implode("\n", $pieces);
        }
        $off = $end + 1;
    }
    $new = implode("\n", $out);
    if (significant($new) !== significant($s)) {
        throw new RuntimeException('Non-whitespace tokens changed during wrapping');
    }
    return $new;
}
function wrapComments(string $s): string
{
    $edits = [];
    foreach (tokenOffsets($s) as [$id, $v, $p]) {
        if ($id !== T_COMMENT || !str_starts_with($v, '//') || str_contains($v, "\n")) continue;
        $base = indentation($s, $p);
        $start = strrpos(substr($s, 0, $p), "\n");
        $column = $p - ($start === false ? 0 : $start + 1);
        if ($column !== strlen($base) || $column + strlen($v) <= 120) continue;
        $body = trim(substr($v, 2));
        if (str_contains($body, 'phpcs') || str_contains($body, 'phpstan')) continue;
        $parts = explode("\n", wordwrap($body, max(30, 114 - $column), "\n", false));
        if (count($parts) < 2) continue;
        $edits[] = [$p, strlen($v), '// ' . implode("\n" . $base . '// ', $parts)];
    }
    foreach (array_reverse($edits) as [$p, $len, $replacement]) {
        $s = substr_replace($s, $replacement, $p, $len);
    }
    return $s;
}
$root = $argv[1];
$changed = 0;
foreach (['src', 'public', 'bin'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $dir));
    foreach ($it as $f) {
        if (!$f->isFile() || $f->getExtension() !== 'php') continue;
        $path = $f->getPathname();
        $source = file_get_contents($path);
        $next = wrapComments(wrapCode(formatLiterals($source)));
        if ($next !== $source) {
            token_get_all($next, TOKEN_PARSE);
            file_put_contents($path, $next);
            ++$changed;
        }
    }
}
echo "Wrapped PHP files: $changed\n";
