<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Exception;

use RuntimeException;

/**
 * `$model->acf` was read while the ACF reader is turned off
 * (pressbridge.acf.enabled is false).
 */
class AcfDisabled extends RuntimeException {}
