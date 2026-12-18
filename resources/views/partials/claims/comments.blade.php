@props(['claim'])

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="section-title">Claim discussion</h2>
            <p class="section-subtitle">Keep all claim-related communication together.</p>
        </div>
        <span class="rounded-full bg-neutral-100 px-2.5 py-1 text-xs font-medium text-neutral-600">{{ $claim->comments->count() }} {{ \Illuminate\Support\Str::plural('comment', $claim->comments->count()) }}</span>
    </div>

    <div class="card-body space-y-5">
        @if ($claim->comments->isEmpty())
            <div class="rounded-lg border border-dashed border-neutral-200 bg-neutral-50 px-4 py-8 text-center">
                <x-ui.icon name="message-square" class="mx-auto size-5 text-neutral-300" />
                <p class="mt-2 text-sm font-medium text-neutral-700">No comments yet</p>
                <p class="mt-0.5 text-xs text-neutral-500">Questions, feedback and document requests will appear here.</p>
            </div>
        @else
            <div class="space-y-5">
                @foreach ($claim->comments as $comment)
                    <div class="flex gap-3">
                        <x-ui.avatar :initials="($comment->user?->initials()) ?? 'SY'" :name="$comment->user?->name" size="sm" />

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-medium text-neutral-900">{{ $comment->user?->name ?? 'System' }}</span>
                                @if ($comment->user?->isAdmin())
                                    <span class="rounded-full bg-neutral-100 px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide text-neutral-500">VWSA</span>
                                @endif
                                <span class="text-xs text-neutral-400">{{ $comment->created_at->diffForHumans() }}</span>
                            </div>
                            <div class="mt-1 whitespace-pre-line text-sm leading-6 text-neutral-600">{{ $comment->body }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($showForm ?? false)
            <div class="border-t border-neutral-100 pt-5">
                <form wire:submit="addComment" class="space-y-3">
                    <label for="comment" class="label">Add a comment</label>
                    <textarea id="comment" wire:model="commentBody" rows="3" class="textarea" placeholder="Ask a question or add context for the review team..."></textarea>
                    @error('commentBody') <p class="error">{{ $message }}</p> @enderror
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-neutral-500">Comments are visible to the dealership and the VWSA review team.</p>
                        <button type="submit" class="btn-secondary" wire:loading.attr="disabled" wire:target="addComment">
                            <x-ui.icon name="send" class="size-4" />
                            Send comment
                        </button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</div>
