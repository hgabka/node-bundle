<?php

namespace Hgabka\NodeBundle\ContentCheck;

use const ENT_HTML5;
use const ENT_QUOTES;

/**
 * The images of a HTML text without an alternative text.
 */
readonly class ImageAltChecker
{
    /**
     * @return list<string> the file names of the images
     */
    public function findInHtml(string $html): array
    {
        preg_match_all('/<img\b[^>]*>/i', $html, $images);

        $missing = [];
        foreach ($images[0] as $image) {
            if (1 === preg_match('/\salt\s*=\s*(?:"\s*[^"\s][^"]*"|\'\s*[^\'\s][^\']*\')/i', $image)) {
                continue;
            }

            preg_match('/\ssrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $image, $source);
            $path = (string) strtok(html_entity_decode(($source[1] ?? '') . ($source[2] ?? ''), ENT_QUOTES | ENT_HTML5), '?');
            $missing[] = rawurldecode(basename($path));
        }

        return $missing;
    }
}
