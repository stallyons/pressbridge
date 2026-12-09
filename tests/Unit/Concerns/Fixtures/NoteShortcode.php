<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Concerns\Fixtures;

use Stallyons\PressBridge\Shortcode;
use Thunder\Shortcode\Shortcode\ShortcodeInterface;

class NoteShortcode implements Shortcode
{
    public function render(ShortcodeInterface $shortcode)
    {
        return '<aside class="'.$shortcode->getParameter('type', 'plain').'">'.$shortcode->getContent().'</aside>';
    }
}
