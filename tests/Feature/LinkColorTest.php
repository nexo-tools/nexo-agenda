<?php

// Text links use the link token, never the button fill (usability pass, F3
// 2026-11-26; same rule as nexoid's LinkColorTest). `text-primary` is the
// colour of a primary button's background: in dark mode (violet-500 on
// slate-900) it measured 4.22:1, under WCAG's 4.5:1 for text. `--nexo-link`
// (violet-700 light, violet-300 dark) is the brand's text-link colour.

it('no link, button or inline text in the views is coloured with the button fill', function () {
    $offenders = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if (! str_ends_with($file->getFilename(), '.blade.php')) {
            continue;
        }

        $source = (string) file_get_contents($file->getPathname());
        // `->` inside a Blade echo is not the end of the tag.
        preg_match_all('/<(?:a|summary|button|span)\b(?:->|[^>])*?\bclass="([^"]*)"/s', $source, $matches);

        foreach ($matches[1] as $class) {
            if (preg_match('/(?:^|\s)(?:hover:)?text-primary(?:-hover)?(?:\s|$)/', $class) === 1) {
                $offenders[] = str_replace(resource_path('views').'/', '', $file->getPathname()).': '.$class;
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('the link token exists in the theme', function () {
    $css = (string) file_get_contents(resource_path('css/app.css'));

    expect($css)->toContain('--color-link: var(--nexo-link);')
        ->and($css)->toContain('--color-link-hover: var(--nexo-link-hover);');
});
