---
title: Comments
description: Read comment threads and write comments that keep the post's comment count right with PressBridge.
---

# Comments

[Back to the docs index](../index.md)

Read comments and write them the way WordPress writes them.

## Comments

```php
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Post;

$post = Post::find(1);
$post->comments()->approved()->get();           // approved comments of every type, replies included
$post->comments()->approved()->topLevel()->ofType('comment')->get();
Comment::pending()->get();                      // also: spam(), inTrash(), ofType('pingback'), ofType([...])
Comment::findByPostId(1);                       // every comment on post 1, any status

$comment = Comment::find(5);
$comment->post;                                 // the Post (null if it was deleted)
$comment->parent;                               // the comment it replies to (also: original)
$comment->replies;                              // direct replies, any status
$comment->user;                                 // the registered User who wrote it (null for visitors)
$comment->isApproved(); $comment->isReply(); $comment->hasReplies();
$comment->meta;                                 // CommentMeta rows; saveMeta(), createMeta() and deleteMeta() work as on posts
$user->comments;                                // a User's comments
```

- Comment queries are `CommentBuilder` instances, so these scopes work on `Comment::query()` and through relations such as `$post->comments()`.
- `inTrash()` matches trashed comments. It is not called `trashed()` because Laravel's soft deletes own that name.
- `ofType('comment')` matches only rows stored as `comment`. Databases from before WordPress 5.5 may store `''` for plain comments, so use `ofType(['comment', ''])` there.

`Comment::compose()` returns a `CommentComposer`, which writes a comment the way WordPress writes one and keeps the post's `comment_count` right:

```php
$comment = Comment::compose()
    ->on($post)                                  // a saved post or a post ID (required)
    ->author('Ada', 'ada@example.com', 'https://ada.example.com')
    ->content(e($request->input('body')))        // stored as given: escape or sanitize it yourself
    ->approved()                                 // the default is pending
    ->meta(['rating' => 5])
    ->save();

Comment::compose()->on($post)->by($user)->replyTo($comment)->content('Thanks!')->save();
```

- **The content is not sanitized. PressBridge stores exactly what you pass, and WordPress themes print comment content as HTML. Escape or sanitize untrusted input (with `e()`, `strip_tags()` or an HTML purifier) before you pass it to `content()`.**
- Setters: `on()`, `author($name, $email = '', $url = '')`, `by($userOrId)` (sets `user_id` and fills an empty name, email or URL from the user's `display_name`, `user_email` and `user_url`), `content()`, `replyTo($commentOrId)` (a comment on the same post), `approved()`, `pending()`, `spam()`, `status()` (`'1'`, `'0'`, `'spam'` or `'trash'`), `at($date)`, `ip()`, `agent()`, `type()`, `meta([...])` and `with([...])` for any other column. Named setters win over `with()` for the same column. `with(['comment_approved' => ...])` stores the value as given, without the status check.
- **The default status is pending (`'0'`)**, so a comment from a public form is never published by accident. WordPress's own low-level writer defaults to approved; call `approved()` for that.
- A new comment gets every column WordPress fills: empty author fields, IP and agent, `comment_karma`, `comment_parent` and `user_id` 0, `comment_date` (now, or `at()`) and `comment_date_gmt` to match. `comment_type` is `comment`, or `''` on a database whose `db_version` is older than WordPress 5.5, as WordPress stored it then.
- `save()` checks that the post exists, that a parent comment is on the same post and that the content is not empty (`InvalidArgumentException` otherwise). It writes the row, the meta and the post's new `comment_count` in one transaction on the post's connection and table prefix. If anything fails, nothing is written.
- `comment_count` counts the post's approved comments of every type, replies, pingbacks and trackbacks included. From WordPress 6.9 on, comments of type `note` are not counted, as WordPress does.
- `compose()` only inserts. A plain `$comment->save()`, `update()` or `delete()` leaves `comment_count` alone: call `$post->recountComments()` (it returns the new count) after you delete a comment or change its `comment_approved`, `comment_post_ID` or `comment_type`. When a comment moves to another post, recount both posts.
- No WordPress hooks run: there are no flood or duplicate checks, no notification emails and no spam filtering.
