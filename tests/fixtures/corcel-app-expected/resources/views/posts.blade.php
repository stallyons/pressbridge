<ul>
    @foreach ($posts as $post)
        <li @class(['page' => $post instanceof \Corcel\Model\Page])>{{ $post->title }}</li>
    @endforeach
</ul>
