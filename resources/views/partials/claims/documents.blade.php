@props(['claim'])

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="section-title">Supporting documents</h2>
            <p class="section-subtitle">{{ $claim->documents->count() }} {{ \Illuminate\Support\Str::plural('file', $claim->documents->count()) }} attached to this claim.</p>
        </div>
    </div>

    @if ($claim->documents->isEmpty())
        <div class="card-body">
            <x-ui.empty-state icon="paperclip" title="No documents uploaded" description="Supporting documents will appear here once attached." />
        </div>
    @else
        <ul class="divide-y divide-neutral-100">
            @foreach ($claim->documents as $document)
                <li class="flex items-center gap-3 px-5 py-3.5">
                    @if ($document->isImage())
                        <a href="{{ route('claims.documents.show', [$claim, $document]) }}" target="_blank" class="block size-11 shrink-0 overflow-hidden rounded-lg border border-neutral-200 bg-neutral-50">
                            <img src="{{ route('claims.documents.show', [$claim, $document]) }}" alt="{{ $document->original_name }}" class="size-full object-cover">
                        </a>
                    @else
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-lg border border-neutral-200 bg-neutral-50 text-neutral-500">
                            <x-ui.icon name="file-text" class="size-5" />
                        </span>
                    @endif

                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium text-neutral-900">{{ $document->original_name }}</p>
                        <p class="mt-0.5 text-xs text-neutral-500">{{ $document->typeLabel() }} · {{ $document->humanSize() }} · {{ $document->created_at->format('d M Y') }}</p>
                    </div>

                    <div class="flex shrink-0 items-center gap-1">
                        <a href="{{ route('claims.documents.show', [$claim, $document]) }}" target="_blank" class="btn-ghost btn-sm" title="View document">
                            <x-ui.icon name="eye" class="size-3.5" />
                            <span class="hidden sm:inline">View</span>
                        </a>
                        <a href="{{ route('claims.documents.show', [$claim, $document, 'download' => 1]) }}" class="btn-ghost btn-sm" title="Download document">
                            <x-ui.icon name="download" class="size-3.5" />
                        </a>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
