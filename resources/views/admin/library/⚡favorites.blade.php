<?php

use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('layouts::admin'), Title('موردعلاقه‌ها')] class extends Component
{
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    #[Computed]
    public function items()
    {
        return auth()->user()
            ->likedPosts()
            ->published()
            ->artworks()
            ->with('user:id,first_name,last_name')
            ->paginate(12);
    }

    public function removeFavorite(int $postId): void
    {
        DB::transaction(function () use ($postId) {
            $deleted = DB::table('post_likes')
                ->where('post_id', $postId)
                ->where('user_id', auth()->id())
                ->delete();

            if ($deleted) {
                DB::table('posts')
                    ->where('id', $postId)
                    ->where('likes_count', '>', 0)
                    ->decrement('likes_count');
            }
        });

        $this->dispatch('notify', type: 'success', message: 'از لیست موردعلاقه‌ها حذف شد.');
    }
};
?>

<div>
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">موردعلاقه‌ها</h5>
    </div>

    <div class="card">
        <div class="card-body">
            <div class="row g-3" wire:loading.class="opacity-50">
                @forelse ($this->items as $post)
                    @php($cfg = $post->typeConfig())
                    <div class="col-md-6 col-xl-4" wire:key="fav-{{ $post->id }}">
                        <div class="border rounded-3 p-3 h-100 d-flex gap-3 align-items-center">
                            @if ($post->image_url || ($post->type === 'visual' && $post->media_url && ! $post->media_is_zip))
                                <img src="{{ $post->image_url ?? $post->media_url }}"
                                     class="rounded flex-shrink-0" width="76" height="76"
                                     style="object-fit: cover" alt="{{ $post->title }}">
                            @else
                                <div class="rounded bg-light d-flex align-items-center justify-content-center flex-shrink-0 text-muted"
                                     style="width: 76px; height: 76px;">
                                    <span wire:ignore><i data-feather="{{ $cfg['icon'] }}"></i></span>
                                </div>
                            @endif

                            <div class="flex-grow-1 min-w-0">
                                <span class="badge bg-primary mb-1">{{ $cfg['label'] }}</span>
                                <h6 class="mb-1 text-truncate">
                                    <a href="{{ $post->url }}" target="_blank" rel="noopener" class="text-body">
                                        {{ $post->title }}
                                    </a>
                                </h6>
                                @if ($post->creator_name)
                                    <div class="small text-muted text-truncate">{{ $post->creator_name }}</div>
                                @endif
                                <div class="mt-2 d-flex gap-2">
                                    <a href="{{ $post->url }}" target="_blank" rel="noopener"
                                       class="btn btn-sm btn-outline-primary py-0 px-2">مشاهده</a>
                                    <button type="button" wire:click="removeFavorite({{ $post->id }})"
                                            class="btn btn-sm btn-outline-danger py-0 px-2">حذف</button>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="col-12 text-center text-muted py-5">
                        هنوز اثری را به موردعلاقه‌ها اضافه نکرده‌اید.
                    </div>
                @endforelse
            </div>

            <div class="mt-3">
                {{ $this->items->links() }}
            </div>
        </div>
    </div>
</div>
