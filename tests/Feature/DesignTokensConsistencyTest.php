<?php

namespace Tests\Feature;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class DesignTokensConsistencyTest extends TestCase
{
    public function test_all_nb_css_variables_referenced_in_resources_are_defined_in_app_css(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertNotFalse($css);

        preg_match_all('/--nb-[a-z0-9-]+(?=\s*:)/', $css, $definedMatches);
        $defined = array_unique($definedMatches[0]);

        $missing = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(resource_path())
        );

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $content = file_get_contents($file->getPathname());
            if ($content === false) {
                continue;
            }

            if (preg_match_all('/var\((--nb-[a-z0-9-]+)\)/', $content, $usedMatches)) {
                foreach ($usedMatches[1] as $token) {
                    if (! in_array($token, $defined, true)) {
                        $relative = str_replace(resource_path().DIRECTORY_SEPARATOR, '', $file->getPathname());
                        $missing[$token][] = $relative;
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $missing,
            'Undefined --nb-* CSS variables found: '.json_encode($missing, JSON_PRETTY_PRINT)
        );
    }
}
