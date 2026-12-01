<?php

use Illuminate\Support\Facades\File;

/*
 * Blade does not compile @js inside the attributes of a component tag (<x-…>): the directive
 * reaches the browser as text and the Alpine handler fails (the delivery dialog and the article
 * delete buttons once did nothing). Component attributes take {{ \Illuminate\Support\Js::from(…) }}.
 */

it('never puts @js in the attributes of a component tag', function () {
    $offenders = collect(File::allFiles(resource_path('views')))
        ->filter(fn (SplFileInfo $file): bool => str_ends_with($file->getFilename(), '.blade.php'))
        ->filter(function (SplFileInfo $file): bool {
            preg_match_all('/<x[-:][\w.:-]+(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/', $file->getContents(), $tags);

            return collect($tags[0])->contains(fn (string $tag): bool => str_contains($tag, '@js('));
        })
        ->map(fn (SplFileInfo $file): string => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});
