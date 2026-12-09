<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Exception;

use InvalidArgumentException;

/**
 * A typed ACF helper, such as `$post->acf->image()`, was called without a field name.
 */
class MissingFieldNameException extends InvalidArgumentException {}
