<?php

namespace App\Http\Controllers;

use Corcel\Acf\FieldFactory;
use Corcel\Model\Page;
use Corcel\Model\Post;
use Illuminate\Http\Request;

class PostController
{
    public function index(Request $request)
    {
        // Corcel\Model\Post in a plain comment is left alone.
        $posts = Post::published()->get();

        return view('posts', ['posts' => $posts, 'type' => Post::class]);
    }

    public function show(int $id): \Corcel\Model\Post
    {
        return \Corcel\Model\Post::findOrFail($id);
    }

    public function page(string $slug): Page
    {
        return Page::slug($slug)->firstOrFail();
    }
}
