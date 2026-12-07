<?php

namespace Maya719\AppAds\Sync;

use Maya719\AppAds\Models\Entry;
use Maya719\AppAds\Parsing\Line;

/**
 * Makes the stored entries match a list of lines. Rows that are no longer in
 * the file are soft-deleted; soft-deleted rows that come back are restored.
 * The caller is responsible for the surrounding transaction.
 */
final class EntrySynchronizer
{
    /**
     * @param  Line[]  $lines
     */
    public function sync(array $lines): SyncSummary
    {
        $active = [];
        $trashed = [];
        $comments = [];

        $rows = Entry::withTrashed()->orderByDesc('deleted_at')->orderBy('id')->get();

        foreach ($rows as $row) {
            if ($row->trashed()) {
                if ($row->dedupe_key !== null) {
                    $trashed[$row->dedupe_key] ??= $row;
                }
            } elseif ($row->type === Line::COMMENT) {
                $comments[(string) $row->comment][] = $row;
            } elseif ($row->dedupe_key !== null) {
                $active[$row->dedupe_key] ??= $row;
            }
        }

        $used = [];
        $added = $restored = $unchanged = 0;

        foreach (array_values($lines) as $position => $line) {
            $attributes = Entry::attributesFromLine($line, $position);

            if ($line->type === Line::COMMENT) {
                $text = (string) $line->comment;
                $row = isset($comments[$text]) ? array_shift($comments[$text]) : null;
                if ($row) {
                    $row->update(['position' => $position]);
                } else {
                    $row = Entry::create($attributes);
                }
                $used[$row->id] = true;

                continue;
            }

            $key = $line->dedupeKey();

            if (isset($active[$key])) {
                $row = $active[$key];
                $row->update($attributes);
                $unchanged++;
            } elseif (isset($trashed[$key])) {
                $row = $trashed[$key];
                $row->restore();
                $row->update($attributes);
                unset($trashed[$key]);
                $restored++;
            } else {
                $row = Entry::create($attributes);
                $added++;
            }

            $used[$row->id] = true;
        }

        $removed = 0;
        foreach ($rows as $row) {
            if ($row->trashed() || isset($used[$row->id])) {
                continue;
            }
            $row->delete();
            if ($row->type !== Line::COMMENT) {
                $removed++;
            }
        }

        return new SyncSummary($added, $removed, $restored, $unchanged);
    }
}
