@props(['claim'])

@php
    $icons = [
        'claim_submitted' => 'send',
        'status_changed' => 'refresh-cw',
        'info_requested' => 'alert-circle',
        'claim_approved' => 'check-circle',
        'claim_rejected' => 'x-circle',
        'reimbursement_paid' => 'banknote',
        'document_uploaded' => 'paperclip',
        'comment_added' => 'message-square',
        'claim_resubmitted' => 'send',
    ];
@endphp

<div class="card">
    <div class="card-header">
        <div>
            <h2 class="section-title">Audit trail</h2>
            <p class="section-subtitle">Every action recorded against this claim.</p>
        </div>
        <span class="rounded-full bg-neutral-100 px-2.5 py-1 text-xs font-medium text-neutral-600">{{ $claim->activities->count() }} events</span>
    </div>

    <div class="card-body">
        @if ($claim->activities->isEmpty())
            <x-ui.empty-state icon="clock" title="No activity yet" description="Claim actions will be recorded here." />
        @else
            <ol class="relative space-y-5 before:absolute before:bottom-1 before:left-[15px] before:top-1 before:w-px before:bg-neutral-200">
                @foreach ($claim->activities as $activity)
                    <li class="relative flex gap-3.5">
                        <span class="relative z-10 flex size-8 shrink-0 items-center justify-center rounded-full border border-neutral-200 bg-white text-neutral-500">
                            <x-ui.icon :name="$icons[$activity->type] ?? 'info'" class="size-3.5" />
                        </span>

                        <div class="min-w-0 flex-1 pt-0.5">
                            <p class="text-sm leading-5 text-neutral-700">{{ $activity->description }}</p>
                            <p class="mt-1 text-xs text-neutral-400">
                                {{ $activity->user?->name ?? 'System' }} · {{ $activity->created_at->format('d M Y, H:i') }}
                            </p>
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</div>
