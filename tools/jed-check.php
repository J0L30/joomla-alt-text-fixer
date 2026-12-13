<?php

/**
 * JED-checker-style audit for Alt Text Fixer: GPL header, _JEXEC guard, manifest license, forbidden functions.
 * Run: php tools/jed-check.php [dir]
 *
 * @package     Lycorax Alt Text Fixer
 * @copyright   (C) 2026 Youssef Ferri, Lycorax Technologies
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

$root     = $argv[1] ?? dirname(__DIR__) . '/src';
$problems = [];
$counts   = ['php' => 0, 'xml' => 0, 'ini' => 0];
$banned   = ['eval', 'base64_decode', 'base64_encode', 'gzinflate', 'gzuncompress', 'str_rot13', 'create_function',
    'assert', 'exec', 'shell_exec', 'system', 'passthru', 'popen', 'proc_open', 'pcntl_exec', 'curl_exec',
    'file_get_contents', 'fsockopen', 'pfsockopen', 'mail', 'phpinfo', 'extract', 'unserialize', 'move_uploaded_file'];
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

foreach ($it as $f) {
    $p   = $f->getPathname();
    $rel = substr($p, strlen($root) + 1);
    $ext = strtolower($f->getExtension());
    $src = file_get_contents($p);

    if (!preg_match('//u', $src)) {
        $problems[] = "$rel: not valid UTF-8";
    }

    if ($ext === 'php') {
        $counts['php']++;
        $head = substr($src, 0, 1500);

        if (!preg_match('/GNU General Public License version 2 or later/', $head)) {
            $problems[] = "$rel: missing GPL header";
        }

        if (!preg_match('/\\\\?defined\(\s*[\'"]_JEXEC[\'"]\s*\)\s*(or|\|\|)\s*die/', $src)) {
            $problems[] = "$rel: missing _JEXEC guard";
        }

        // Tokenise so strings and comments never count as calls.
        $toks = token_get_all($src);
        foreach ($toks as $i => $t) {
            if (is_array($t) && $t[0] === T_EVAL) {
                $problems[] = "$rel:{$t[2]}: forbidden construct eval";
                continue;
            }
            if (!is_array($t) || $t[0] !== T_STRING && $t[0] !== T_NAME_FULLY_QUALIFIED) {
                continue;
            }
            $name = strtolower(ltrim($t[1], '\\'));
            if (!in_array($name, $banned, true)) {
                continue;
            }
            // Next non-whitespace token must be "(" and previous must not be -> :: function (a method or declaration).
            $j = $i + 1;
            while (isset($toks[$j]) && is_array($toks[$j]) && $toks[$j][0] === T_WHITESPACE) $j++;
            $k = $i - 1;
            while ($k >= 0 && is_array($toks[$k]) && $toks[$k][0] === T_WHITESPACE) $k--;
            $prev = $toks[$k] ?? null;
            $isMember = is_array($prev) && in_array($prev[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
            if (($toks[$j] ?? null) === '(' && !$isMember) {
                $problems[] = "$rel:{$t[2]}: forbidden function $name()";
            }
        }
        if (preg_match('/^\s*\?>\s*$/', substr($src, -10)) && !str_contains($rel, 'tmpl/')) {
            $problems[] = "$rel: closing ?> at end of class file";
        }
    } elseif ($ext === 'xml') {
        $counts['xml']++;
        libxml_use_internal_errors(true);
        $x = simplexml_load_string($src);
        if ($x === false) {
            $problems[] = "$rel: XML does not parse";
            continue;
        }
        if ($x->getName() === 'extension') {
            if (!preg_match('/GNU General Public License version 2 or later|GPL/i', (string) $x->license)) {
                $problems[] = "$rel: manifest without GPL <license>";
            }
            foreach (['name', 'version', 'author', 'creationDate', 'copyright', 'description'] as $tag) {
                if (trim((string) $x->$tag) === '') {
                    $problems[] = "$rel: manifest missing <$tag>";
                }
            }
        }
    } elseif ($ext === 'ini') {
        $counts['ini']++;
        if (@parse_ini_string($src, false, INI_SCANNER_RAW) === false) {
            $problems[] = "$rel: ini does not parse";
        }
        if (str_starts_with($src, "\xEF\xBB\xBF")) {
            $problems[] = "$rel: ini has a BOM";
        }
    } elseif (in_array($ext, ['zip', 'exe', 'phar', 'sh'], true)) {
        $problems[] = "$rel: unexpected file type";
    }
}

printf("Checked %d PHP, %d XML, %d INI files under %s\n", $counts['php'], $counts['xml'], $counts['ini'], $root);
foreach ($problems as $p) {
    echo "ISSUE: $p\n";
}
echo $problems ? count($problems) . " issue(s)\n" : "No issues\n";
exit($problems ? 1 : 0);
