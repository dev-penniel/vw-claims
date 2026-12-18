@props(['claim', 'showDealership' => false])

<div class="card">
    <div class="card-header">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-medium text-neutral-500">{{ $claim->reference }}</span>
                <x-ui.status-badge :status="$claim->status" />
            </div>
            <h2 class="mt-1 text-lg font-semibold tracking-tight text-neutral-900">{{ $claim->title }}</h2>
            <p class="mt-0.5 text-sm text-neutral-500">{{ $claim->category->name }} · {{ $claim->event_date->format('d F Y') }}</p>
        </div>

        @isset($actions)
            <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
        @endisset
    </div>

    <div class="card-body">
        @if ($claim->description)
            <p class="max-w-3xl whitespace-pre-line text-sm leading-6 text-neutral-600">{{ $claim->description }}</p>
        @endif

        <dl class="mt-5 grid gap-x-8 gap-y-4 border-t border-neutral-100 pt-5 text-sm sm:grid-cols-2 lg:grid-cols-4">
            @if ($showDealership)
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-neutral-400">Dealership</dt>
                    <dd class="mt-1 font-medium text-neutral-900">{{ $claim->dealership->name }}</dd>
                    <dd class="text-xs text-neutral-500">{{ $claim->dealership->code }} · {{ $claim->dealership->city }}</dd>
                </div>
            @endif

            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-neutral-400">Supplier</dt>
                <dd class="mt-1 font-medium text-neutral-900">{{ $claim->supplier_name }}</dd>
                @if ($claim->supplier_contact)
                    <dd class="text-xs text-neutral-500">{{ $claim->supplier_contact }}</dd>
                @endif
            </div>

            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-neutral-400">Submitted</dt>
                <dd class="mt-1 font-medium text-neutral-900">{{ $claim->submitted_at?->format('d M Y') ?? '—' }}</dd>
                <dd class="text-xs text-neutral-500">{{ $claim->submitter?->name ?? 'Dealership' }}</dd>
            </div>

            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-neutral-400">Reviewed by</dt>
                <dd class="mt-1 font-medium text-neutral-900">{{ $claim->reviewer?->name ?? 'Awaiting review' }}</dd>
                <dd class="text-xs text-neutral-500">{{ $claim->reviewed_at?->format('d M Y') ?? '—' }}</dd>
            </div>

            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-neutral-400">Documents</dt>
                <dd class="mt-1 font-medium text-neutral-900">{{ $claim->documents->count() }} attached</dd>
                <dd class="text-xs text-neutral-500">{{ $claim->documents->pluck('type')->unique()->count() }} document types</dd>
            </div>
        </dl>
    </div>
</div>
