<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class PostReactionController extends Controller
{
    public function toggleLike(Post $post): JsonResponse
    {
        $this->ensureArtworkPublished($post);

        $user = auth()->user();
        if (! $user) {
            return response()->json(['message' => 'برای پسندیدن باید وارد حساب کاربری شوید.'], 401);
        }

        $liked = DB::transaction(function () use ($post, $user) {
            $exists = DB::table('post_likes')
                ->where('post_id', $post->id)
                ->where('user_id', $user->id)
                ->exists();

            if ($exists) {
                DB::table('post_likes')
                    ->where('post_id', $post->id)
                    ->where('user_id', $user->id)
                    ->delete();

                DB::table('posts')
                    ->where('id', $post->id)
                    ->where('likes_count', '>', 0)
                    ->decrement('likes_count');

                return false;
            }

            DB::table('post_likes')->insert([
                'post_id' => $post->id,
                'user_id' => $user->id,
                'created_at' => now(),
            ]);

            DB::table('posts')->where('id', $post->id)->increment('likes_count');

            return true;
        });

        $count = (int) DB::table('posts')->where('id', $post->id)->value('likes_count');

        return response()->json([
            'liked' => $liked,
            'count' => $count,
        ]);
    }

    public function toggleBookmark(Post $post): JsonResponse
    {
        $this->ensureArtworkPublished($post);

        $user = auth()->user();
        if (! $user) {
            return response()->json(['message' => 'برای ذخیره کردن باید وارد حساب کاربری شوید.'], 401);
        }

        $exists = DB::table('post_bookmarks')
            ->where('post_id', $post->id)
            ->where('user_id', $user->id)
            ->exists();

        if ($exists) {
            DB::table('post_bookmarks')
                ->where('post_id', $post->id)
                ->where('user_id', $user->id)
                ->delete();
            $bookmarked = false;
        } else {
            DB::table('post_bookmarks')->insert([
                'post_id' => $post->id,
                'user_id' => $user->id,
                'created_at' => now(),
            ]);
            $bookmarked = true;
        }

        return response()->json([
            'bookmarked' => $bookmarked,
        ]);
    }

    private function ensureArtworkPublished(Post $post): void
    {
        abort_unless(
            $post->isArtwork() && $post->status === 'published' && $post->published_at?->isPast(),
            404
        );
    }
}
