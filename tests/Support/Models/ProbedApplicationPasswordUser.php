<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Meta\UserMeta;
use Stallyons\PressBridge\Model\User;

/**
 * A user whose application password seams are observable: it counts item
 * checks and write attempts, and can run a change just before the write.
 */
class ProbedApplicationPasswordUser extends User
{
    /** @var (Closure(): void)|null */
    public ?Closure $change = null;

    public int $writes = 0;

    public int $checks = 0;

    protected function beforeApplicationPasswordWrite(): void
    {
        $this->writes++;

        if ($this->change !== null) {
            ($this->change)();
        }
    }

    /**
     * @param  mixed  $stored
     */
    protected function applicationPasswordMatches(#[\SensitiveParameter] string $plain, #[\SensitiveParameter] $stored): bool
    {
        $this->checks++;

        return parent::applicationPasswordMatches($plain, $stored);
    }

    /**
     * @return Builder<Meta>
     */
    public function writeQueryFor(UserMeta $row, string $old): Builder
    {
        return $this->applicationPasswordWriteQuery($row, $old);
    }
}
