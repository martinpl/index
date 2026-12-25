<?php

namespace Comments;

use App\Support\PackageServiceProvider;
use Comments\Blocks\Comments;
use Comments\Entries\Comment;
use Comments\Settings\Discussion;

/**
 * Lets visitors comment on the entries of the types with the `comments` feature, where layouts place the comments block,
 * moderated on the page of the comments in the dashboard.
 */
class CommentsServiceProvider extends PackageServiceProvider
{
    public function boot(): void
    {
        $this->addEntryFeature('comments');
        $this->addEntryTypes([Comment::class]);
        $this->addBlockTypes([Comments::class]);
        $this->addSettings(['discussion' => Discussion::config()]);
        $this->addViews();
    }
}
