<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;

/**
 * With pressbridge.connection = null the post reports no connection name,
 * while a model loaded with ->on('...') names the same connection: both
 * are on one connection, so the models can be linked.
 */
class TermWritesConnectionTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        // An in-memory default connection, so nothing lands in a shared database.
        $app['config']->set('database.connections.app_default', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => 'wp_',
        ]);
        $app['config']->set('database.default', 'app_default');
        $app['config']->set('pressbridge.connection', null);
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        parent::tearDown();
    }

    public function test_models_named_by_the_default_connection_can_be_linked(): void
    {
        $db = $this->app['db']->connection();
        WordPressSchema::create($db->getPdo());
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 'Sport', 'slug' => 'sport', 'term_group' => 0],
        ]);
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 11, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 12, 'term_id' => 2, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
        ]);

        // A post made from a raw row keeps the null connection name.
        $db->table('posts')->insert(['ID' => 1, 'post_type' => 'post', 'post_status' => 'publish']);
        $post = (new Post)->newFromBuilder((array) $db->table('posts')->where('ID', 1)->first());
        $this->assertInstanceOf(Post::class, $post);
        $this->assertNull($post->getConnectionName());

        $term = Term::on('app_default')->find(1);
        $this->assertInstanceOf(Term::class, $term);
        $this->assertSame('app_default', $term->getConnectionName());
        $taxonomy = Taxonomy::on('app_default')->find(12);
        $this->assertInstanceOf(Taxonomy::class, $taxonomy);

        $post->attachTerms('category', [$term, $taxonomy]);

        $links = array_map('intval', $db->table('term_relationships')->where('object_id', 1)->orderBy('term_taxonomy_id')->pluck('term_taxonomy_id')->all());
        $this->assertSame([11, 12], $links);
    }
}
