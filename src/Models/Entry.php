<?php

namespace Maya719\AppAds\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Maya719\AppAds\Parsing\Line;

/**
 * One line of the stored app-ads.txt. Never force-deleted by the package.
 */
class Entry extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'position' => 'integer',
    ];

    public function getTable(): string
    {
        return config('app-ads.tables.entries', 'app_ads_entries');
    }

    public function toLine(): Line
    {
        return new Line(
            $this->type,
            0,
            domain: $this->domain,
            publisherId: $this->publisher_id,
            relationship: $this->relationship,
            certAuthorityId: $this->cert_authority_id,
            extension: $this->extension,
            variableName: $this->variable_name,
            variableValue: $this->variable_value,
            comment: $this->comment,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function attributesFromLine(Line $line, int $position): array
    {
        return [
            'type' => $line->type,
            'position' => $position,
            'domain' => $line->domain,
            'publisher_id' => $line->publisherId,
            'relationship' => $line->relationship,
            'cert_authority_id' => $line->certAuthorityId,
            'extension' => $line->extension,
            'variable_name' => $line->variableName,
            'variable_value' => $line->variableValue,
            'comment' => $line->comment,
            'dedupe_key' => $line->dedupeKey(),
        ];
    }
}
