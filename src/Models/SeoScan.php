<?php

declare(strict_types=1);

namespace Magna\Seo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One run of the site scan, with a rollup of how many URLs were checked and how
 * many issues were found.
 *
 * @property int $id
 * @property int $url_count
 * @property int $issue_count
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class SeoScan extends Model
{
    protected $table = 'seo_scans';

    /** @var list<string> */
    protected $fillable = ['url_count', 'issue_count'];

    /**
     * @return HasMany<SeoScanIssue, $this>
     */
    public function issues(): HasMany
    {
        return $this->hasMany(SeoScanIssue::class);
    }
}
