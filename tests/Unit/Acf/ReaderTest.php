<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use BadMethodCallException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Exception\AcfDisabled;
use Stallyons\PressBridge\Acf\Exception\MissingFieldNameException;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The ACF reader's guards: typed helpers and the enabled switch.
 */
class ReaderTest extends TestCase
{
    protected function tearDown(): void
    {
        Acf::enable(true);
        parent::tearDown();
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_missing_field_name_throws(): void
    {
        $this->expectException(MissingFieldNameException::class);
        $this->expectExceptionMessage('The field name is missing');

        (new AdvancedCustomFields(new Post))->image();
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_unknown_helper_throws(): void
    {
        $this->expectException(BadMethodCallException::class);

        (new AdvancedCustomFields(new Post))->notAType('pb_text');
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_every_reader_model_has_acf(): void
    {
        foreach ([new Post, new Term, new Taxonomy, new User, new Comment] as $model) {
            $reader = $model->acf;

            $this->assertInstanceOf(AdvancedCustomFields::class, $reader);
            $this->assertSame($model, $reader->owner());
        }
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_disabled_throws(): void
    {
        Acf::enable(false);

        $this->expectException(AcfDisabled::class);
        $this->expectExceptionMessage('The ACF reader is turned off (pressbridge.acf.enabled is false, or Acf::enable(false) was called).');

        (new Post)->acf;
    }
}
