<?php

declare(strict_types=1);

test('livewire and alpine view attributes have balanced brackets', function () {
    $views = dirname(__DIR__, 2).'/resources/views';
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views));

    $failures = [];

    foreach ($files as $file) {
        if (! $file->isFile()) {
            continue;
        }

        $name = $file->getFilename();
        if (! str_ends_with($name, '.blade.php') && ! str_ends_with($name, '.php')) {
            continue;
        }

        $lines = file($file->getPathname());
        if ($lines === false) {
            continue;
        }

        foreach ($lines as $index => $line) {
            $pattern = '/(?<![\w:-])(wire:[^\s=]+|x-on:[^\s=]+|@click[^\s=]*)\s*=\s*"([^"]*)"/';
            if (! preg_match_all($pattern, $line, $matches, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($matches as $match) {
                $attribute = $match[1];
                $value = preg_replace('/\{\{.*?\}\}/s', 'X', $match[2]);

                $openParen = substr_count($value, '(');
                $closeParen = substr_count($value, ')');
                $openBracket = substr_count($value, '[');
                $closeBracket = substr_count($value, ']');

                if ($openParen !== $closeParen || $openBracket !== $closeBracket) {
                    $relative = ltrim(str_replace(dirname(__DIR__, 2), '', $file->getPathname()), '/');
                    $failures[] = $relative.':'.($index + 1).' '.$attribute;
                }
            }
        }
    }

    expect($failures)->toBeEmpty('Unbalanced brackets in view attributes: '.implode(', ', $failures));
});
