<?php

namespace Maya719\AppAds\Rendering;

use Maya719\AppAds\Parsing\Line;

/**
 * Turns lines back into app-ads.txt text. The one place output format is defined.
 */
final class Renderer
{
    public function renderLine(Line $line): string
    {
        if ($line->type === Line::COMMENT) {
            return '# '.$line->comment;
        }

        if ($line->type === Line::VARIABLE) {
            $out = $line->variableName.'='.$line->variableValue;
        } else {
            $out = $line->domain.', '.$line->publisherId.', '.$line->relationship;
            if ($line->certAuthorityId !== null) {
                $out .= ', '.$line->certAuthorityId;
            }
            if ($line->extension !== null) {
                $out .= ';'.$line->extension;
            }
        }

        if ($line->comment !== null) {
            $out .= ' # '.$line->comment;
        }

        return $out;
    }

    /**
     * @param  iterable<Line>  $lines
     */
    public function render(iterable $lines): string
    {
        $out = [];
        foreach ($lines as $line) {
            $out[] = $this->renderLine($line);
        }

        return $out === [] ? '' : implode("\n", $out)."\n";
    }
}
