<?php

declare(strict_types=1);

namespace Magna\Seo\Commands;

use Illuminate\Console\Command;
use Magna\Seo\Import\SeoMetaMapper;
use Magna\Seo\Import\WxrParser;

/**
 * Previews a WordPress WXR export: how many posts it holds and how many carry
 * Yoast / Rank Math SEO meta the mapper can import. Applying the import onto Magna
 * content needs a content type to match posts against, so this is a dry run.
 */
final class SeoImportCommand extends Command
{
    protected $signature = 'seo:import {file : Path to a WordPress WXR (.xml) export}';

    protected $description = 'Preview the SEO meta importable from a WordPress WXR export.';

    public function handle(WxrParser $parser, SeoMetaMapper $mapper): int
    {
        $file = (string) $this->argument('file');

        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        $posts = $parser->parse((string) file_get_contents($file));

        if ($posts === []) {
            $this->warn('No posts found — the file may not be a valid WXR export.');

            return self::SUCCESS;
        }

        $withSeo = 0;
        foreach ($posts as $post) {
            if ($mapper->map($post->postmeta) !== null) {
                $withSeo++;
            }
        }

        $this->info('Parsed '.count($posts)." posts; {$withSeo} carry Yoast / Rank Math SEO meta.");
        $this->line('Preview only — applying onto Magna content needs a content type to match posts against.');

        return self::SUCCESS;
    }
}
