<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Pages load their own CSS/JS from public/assets with @pageStyle / @pageScript
 * (see AppServiceProvider). Every file a view names must exist, and the moved
 * files must be plain CSS/JS: server values reach scripts through a small
 * window.<page> settings object in the view, never Blade inside the file.
 */
class PageAssetsTest extends TestCase
{
    public function test_every_page_asset_a_view_names_exists(): void
    {
        $missing = [];
        foreach (File::allFiles(resource_path('views')) as $view) {
            preg_match_all("/@page(Style|Script)\('([^']+)'\)/", $view->getContents(), $m, PREG_SET_ORDER);
            foreach ($m as [, $kind, $path]) {
                $file = public_path('assets/'.($kind === 'Style' ? "css/$path.css" : "js/$path.js"));
                if (! is_file($file)) {
                    $missing[] = $view->getRelativePathname()." → $file";
                }
            }
        }

        $this->assertSame([], $missing);
    }

    public function test_page_assets_contain_no_blade(): void
    {
        $withBlade = [];
        foreach (['css', 'js'] as $dir) {
            foreach (File::allFiles(public_path("assets/$dir")) as $file) {
                if (preg_match('/\{\{|\{!!|@(json|if|endif|php|foreach|csrf)\b/', $file->getContents())) {
                    $withBlade[] = $file->getRelativePathname();
                }
            }
        }

        $this->assertSame([], $withBlade);
    }

    public function test_directives_link_the_file_with_a_version(): void
    {
        $html = \Illuminate\Support\Facades\Blade::render("@pageStyle('pages/hotel-details') @pageScript('pages/hotels')");

        $this->assertMatchesRegularExpression('#<link rel="stylesheet" href="[^"]*/assets/css/pages/hotel-details\.css\?v=\d+">#', $html);
        $this->assertMatchesRegularExpression('#<script src="[^"]*/assets/js/pages/hotels\.js\?v=\d+"></script>#', $html);
    }
}
