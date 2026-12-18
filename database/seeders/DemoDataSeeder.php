<?php

namespace Database\Seeders;

use App\Enums\ClaimStatus;
use App\Models\ActivityCategory;
use App\Models\BudgetAllocation;
use App\Models\Claim;
use App\Models\ClaimActivity;
use App\Models\ClaimComment;
use App\Models\ClaimDocument;
use App\Models\Dealership;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ClaimStatusChangedNotification;
use App\Notifications\ClaimSubmittedNotification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DemoDataSeeder extends Seeder
{
    private int $referenceCounter = 0;

    private int $year;

    public function run(): void
    {
        $this->year = (int) now()->year;

        $this->seedSettings();
        $this->ensureDemoDocuments();

        $admins = $this->seedAdministrators();
        [$dealerships, $demoDealership] = $this->seedDealerships();
        $categories = $this->seedCategories();

        $demoDealer = User::query()->where('email', 'dealer@vwsa.co.za')->firstOrFail();

        $this->seedClaims($dealerships, $categories, $admins, $demoDealership, $demoDealer);
        $this->seedNotifications($admins, $demoDealer);
    }

    private function seedSettings(): void
    {
        $settings = [
            'financial_year' => $this->year,
            'default_annual_budget_cents' => 10_000_000,
            'max_claim_cents' => 15_000_000,
            'submission_window_days' => 45,
            'low_budget_warning_percentage' => 80,
            'organisation_name' => 'Volkswagen South Africa',
            'programme_name' => 'Dealership Marketing Fund',
        ];

        foreach ($settings as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => (string) $value]);
        }
    }

    /**
     * @return array<int, User>
     */
    private function seedAdministrators(): array
    {
        $hashedPassword = Hash::make('password');

        $admins = [
            [
                'name' => 'Thandi Nkosi',
                'email' => 'admin@vwsa.co.za',
                'job_title' => 'Marketing Fund Administrator',
                'phone' => '+27 11 889 1000',
            ],
            [
                'name' => 'Pieter van Wyk',
                'email' => 'pieter@vwsa.co.za',
                'job_title' => 'Dealer Marketing Manager',
                'phone' => '+27 11 889 1042',
            ],
        ];

        return collect($admins)->map(fn (array $admin) => User::query()->updateOrCreate(
            ['email' => $admin['email']],
            [
                ...$admin,
                'role' => User::ROLE_ADMIN,
                'password' => $hashedPassword,
                'email_verified_at' => now(),
            ],
        ))->all();
    }

    /**
     * @return array{0: array<int, Dealership>, 1: Dealership}
     */
    private function seedDealerships(): array
    {
        $locations = [
            ['Sandton', 'Gauteng', 'Johannesburg North'],
            ['Midrand', 'Gauteng', 'Johannesburg North'],
            ['Pretoria', 'Gauteng', 'Tshwane'],
            ['Centurion', 'Gauteng', 'Tshwane'],
            ['Randburg', 'Gauteng', 'Johannesburg West'],
            ['Roodepoort', 'Gauteng', 'Johannesburg West'],
            ['Germiston', 'Gauteng', 'East Rand'],
            ['Benoni', 'Gauteng', 'East Rand'],
            ['Boksburg', 'Gauteng', 'East Rand'],
            ['Vereeniging', 'Gauteng', 'Vaal'],
            ['Kempton Park', 'Gauteng', 'East Rand'],
            ['Fourways', 'Gauteng', 'Johannesburg North'],
            ['Cape Town', 'Western Cape', 'Cape Metro'],
            ['Stellenbosch', 'Western Cape', 'Cape Winelands'],
            ['Paarl', 'Western Cape', 'Cape Winelands'],
            ['George', 'Western Cape', 'Garden Route'],
            ['Somerset West', 'Western Cape', 'Cape Winelands'],
            ['Bellville', 'Western Cape', 'Cape Metro'],
            ['Durban', 'KwaZulu-Natal', 'eThekwini'],
            ['Umhlanga', 'KwaZulu-Natal', 'eThekwini'],
            ['Pietermaritzburg', 'KwaZulu-Natal', 'uMgungundlovu'],
            ['Richards Bay', 'KwaZulu-Natal', 'uThungulu'],
            ['Ballito', 'KwaZulu-Natal', 'iLembe'],
            ['Port Elizabeth', 'Eastern Cape', 'Nelson Mandela Bay'],
            ['East London', 'Eastern Cape', 'Buffalo City'],
            ['Mthatha', 'Eastern Cape', 'OR Tambo'],
            ['Bloemfontein', 'Free State', 'Mangaung'],
            ['Welkom', 'Free State', 'Lejweleputswa'],
            ['Bethlehem', 'Free State', 'Thabo Mofutsanyana'],
            ['Polokwane', 'Limpopo', 'Capricorn'],
            ['Tzaneen', 'Limpopo', 'Mopani'],
            ['Thohoyandou', 'Limpopo', 'Vhembe'],
            ['Nelspruit', 'Mpumalanga', 'Ehlanzeni'],
            ['Witbank', 'Mpumalanga', 'Nkangala'],
            ['Secunda', 'Mpumalanga', 'Gert Sibande'],
            ['Rustenburg', 'North West', 'Bojanala'],
            ['Potchefstroom', 'North West', 'Dr Kenneth Kaunda'],
            ['Klerksdorp', 'North West', 'Dr Kenneth Kaunda'],
            ['Kimberley', 'Northern Cape', 'Frances Baard'],
            ['Upington', 'Northern Cape', 'ZF Mgcawu'],
        ];

        $groups = ['Barons', 'Hatfield', 'Motus'];
        $names = [];

        foreach ($groups as $group) {
            foreach ($locations as [$city, $province, $region]) {
                $names[] = [
                    'name' => $group.' Volkswagen '.$city,
                    'city' => $city,
                    'province' => $province,
                    'region' => $region,
                ];
            }
        }

        $names[0]['name'] = 'Sandton Volkswagen';

        $dealerships = [];
        $demoDealership = null;
        $hashedPassword = Hash::make('password');

        foreach ($names as $index => $data) {
            $code = 'VW-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT);
            $isDemo = $index === 0;

            $dealership = Dealership::query()->updateOrCreate(
                ['code' => $code],
                [
                    'name' => $data['name'],
                    'slug' => Str::slug($data['name']),
                    'city' => $data['city'],
                    'province' => $data['province'],
                    'region' => $data['region'],
                    'contact_name' => $isDemo ? 'Lerato Mokoena' : fake()->name(),
                    'contact_email' => $isDemo ? 'lerato@vwsa.demo' : 'marketing.'.strtolower($code).'@vwsa.demo',
                    'contact_phone' => '+27 '.fake()->numerify('## ### ####'),
                    'is_active' => $index % 29 !== 0 || $isDemo,
                ],
            );

            $dealerships[] = $dealership;

            if ($isDemo) {
                $demoDealership = $dealership;
            }

            User::query()->updateOrCreate(
                ['email' => $isDemo ? 'dealer@vwsa.co.za' : 'dealer.'.strtolower($code).'@vwsa.demo'],
                [
                    'name' => $isDemo ? 'Lerato Mokoena' : fake()->name(),
                    'role' => User::ROLE_DEALERSHIP,
                    'dealership_id' => $dealership->id,
                    'job_title' => fake()->randomElement(['Marketing Manager', 'Dealer Principal', 'Marketing Coordinator', 'Sales Manager']),
                    'phone' => $dealership->contact_phone,
                    'password' => $hashedPassword,
                    'email_verified_at' => now(),
                ],
            );

            $allocated = $isDemo
                ? 10_000_000
                : random_int(160, 500) * 50_000;

            BudgetAllocation::query()->updateOrCreate(
                ['dealership_id' => $dealership->id, 'year' => $this->year],
                ['allocated_cents' => $allocated, 'notes' => 'Annual marketing fund allocation.'],
            );

            BudgetAllocation::query()->updateOrCreate(
                ['dealership_id' => $dealership->id, 'year' => $this->year - 1],
                ['allocated_cents' => (int) round($allocated * 0.9 / 1000) * 1000, 'notes' => 'Prior financial year allocation.'],
            );
        }

        return [$dealerships, $demoDealership];
    }

    /**
     * @return array<string, ActivityCategory>
     */
    private function seedCategories(): array
    {
        $categories = [
            [
                'name' => 'Golf Day',
                'slug' => 'golf-day',
                'description' => 'Dealer-hosted golf days, customer events and charity tournaments.',
                'reimbursement_percentage' => 50,
                'submission_window_days' => 45,
                'requires_invoice' => true,
                'requires_proof_of_payment' => true,
                'requires_photos' => true,
                'requires_screenshot' => false,
            ],
            [
                'name' => 'Digital Advertising',
                'slug' => 'digital-advertising',
                'description' => 'Paid search, social media, display and digital campaign placements.',
                'reimbursement_percentage' => 40,
                'submission_window_days' => 30,
                'requires_invoice' => true,
                'requires_proof_of_payment' => true,
                'requires_photos' => false,
                'requires_screenshot' => true,
            ],
            [
                'name' => 'Event Activation',
                'slug' => 'event-activation',
                'description' => 'Shopping centre activations, ride-and-drive events and experiential marketing.',
                'reimbursement_percentage' => 50,
                'submission_window_days' => 45,
                'requires_invoice' => true,
                'requires_proof_of_payment' => true,
                'requires_photos' => true,
                'requires_screenshot' => false,
            ],
            [
                'name' => 'Sponsorship',
                'slug' => 'sponsorship',
                'description' => 'Local sports, community and cultural sponsorship agreements.',
                'reimbursement_percentage' => 30,
                'submission_window_days' => 60,
                'requires_invoice' => true,
                'requires_proof_of_payment' => true,
                'requires_photos' => true,
                'requires_screenshot' => false,
            ],
            [
                'name' => 'Brand Launch',
                'slug' => 'brand-launch',
                'description' => 'New model launches and showroom reveal events.',
                'reimbursement_percentage' => 60,
                'submission_window_days' => 60,
                'requires_invoice' => true,
                'requires_proof_of_payment' => true,
                'requires_photos' => true,
                'requires_screenshot' => false,
            ],
            [
                'name' => 'CSI Initiative',
                'slug' => 'csi-initiative',
                'description' => 'Community, education and environmental initiatives supported by the dealership.',
                'reimbursement_percentage' => 50,
                'submission_window_days' => 90,
                'requires_invoice' => true,
                'requires_proof_of_payment' => true,
                'requires_photos' => true,
                'requires_screenshot' => false,
            ],
            [
                'name' => 'Print & Radio',
                'slug' => 'print-and-radio',
                'description' => 'Local newspaper, magazine and radio advertising.',
                'reimbursement_percentage' => 35,
                'submission_window_days' => 30,
                'requires_invoice' => true,
                'requires_proof_of_payment' => true,
                'requires_photos' => false,
                'requires_screenshot' => false,
            ],
            [
                'name' => 'Customer Experience',
                'slug' => 'customer-experience',
                'description' => 'Customer appreciation, loyalty and showroom experience activities.',
                'reimbursement_percentage' => 45,
                'submission_window_days' => 45,
                'requires_invoice' => true,
                'requires_proof_of_payment' => true,
                'requires_photos' => true,
                'requires_screenshot' => false,
            ],
        ];

        $seeded = [];

        foreach ($categories as $category) {
            $seeded[$category['slug']] = ActivityCategory::query()->updateOrCreate(
                ['slug' => $category['slug']],
                [...$category, 'is_active' => true],
            );
        }

        return $seeded;
    }

    /**
     * @param  array<int, Dealership>  $dealerships
     * @param  array<string, ActivityCategory>  $categories
     * @param  array<int, User>  $admins
     */
    private function seedClaims(array $dealerships, array $categories, array $admins, Dealership $demoDealership, User $demoDealer): void
    {
        $categorySlugs = array_keys($categories);
        $titles = [
            'golf-day' => ['Annual Dealer Golf Day', 'Customer Golf Challenge', 'Charity Golf Day'],
            'digital-advertising' => ['Model Range Digital Campaign', 'Spring Sales Social Media Campaign', 'Google Search Campaign'],
            'event-activation' => ['Shopping Centre Activation', 'Ride and Drive Weekend', 'Showroom Open Day'],
            'sponsorship' => ['Local Rugby Club Sponsorship', 'Community Festival Sponsorship', 'Schools Sports Sponsorship'],
            'brand-launch' => ['New Model Showroom Launch', 'Dealer Brand Reveal Evening', 'Model Launch Customer Preview'],
            'csi-initiative' => ['School Library Initiative', 'Community Food Drive', 'Environmental Clean-up Drive'],
            'print-and-radio' => ['Local Radio Campaign', 'Newspaper Sales Feature', 'Regional Magazine Insert'],
            'customer-experience' => ['Customer Appreciation Evening', 'Service Customer Thank-you Event', 'Loyalty Programme Activation'],
        ];

        $suppliers = ['Corporate Events SA', 'Vuka Media Group', 'Blue Ocean Promotions', 'Highveld Golf Club', 'Prime Radio (Pty) Ltd', 'Metro Print Works', 'Sunrise Activations', 'The Sponsorship Co.', 'Digital Edge Agency', 'Greenline CSI Projects'];
        $weightedStatuses = array_merge(
            array_fill(0, 30, ClaimStatus::Submitted),
            array_fill(0, 18, ClaimStatus::UnderReview),
            array_fill(0, 12, ClaimStatus::InfoRequested),
            array_fill(0, 20, ClaimStatus::Approved),
            array_fill(0, 8, ClaimStatus::Rejected),
            array_fill(0, 24, ClaimStatus::Paid),
        );

        $demoStatuses = [
            ClaimStatus::InfoRequested,
            ClaimStatus::Approved,
            ClaimStatus::Paid,
            ClaimStatus::UnderReview,
            ClaimStatus::Submitted,
            ClaimStatus::Rejected,
            ClaimStatus::Paid,
            ClaimStatus::Approved,
        ];

        $yearStart = now()->startOfYear();
        $daysAvailable = max(40, (int) $yearStart->diffInDays(today()) - 5);

        foreach ($dealerships as $dealerIndex => $dealership) {
            $isDemo = $dealership->id === $demoDealership->id;
            $claimCount = $isDemo ? count($demoStatuses) : random_int(0, 3);
            $dealerUser = $dealership->users()->first();

            for ($i = 0; $i < $claimCount; $i++) {
                $categorySlug = $categorySlugs[array_rand($categorySlugs)];
                $category = $categories[$categorySlug];
                $status = $isDemo ? $demoStatuses[$i] : $weightedStatuses[array_rand($weightedStatuses)];

                $eventDate = $yearStart->copy()->addDays(random_int(5, $daysAvailable));
                $submittedAt = $eventDate->copy()->addDays(random_int(1, 7));
                if ($submittedAt->isFuture()) {
                    $submittedAt = now()->subDays(random_int(1, 10));
                }

                $expenditure = random_int(25, 180) * 10_000;
                $percentage = $category->reimbursement_percentage;
                $expected = (int) round($expenditure * $percentage / 100);

                $reviewedAt = null;
                $paidAt = null;
                $approvedAmount = null;
                $decisionNotes = null;

                if (in_array($status, [ClaimStatus::InfoRequested, ClaimStatus::Approved, ClaimStatus::Rejected, ClaimStatus::Paid], true)) {
                    $reviewedAt = $submittedAt->copy()->addDays(random_int(1, 5));
                    if ($reviewedAt->isFuture()) {
                        $reviewedAt = now()->subDay();
                    }
                }

                if ($status === ClaimStatus::Approved || $status === ClaimStatus::Paid) {
                    $approvedAmount = $expected;
                }

                if ($status === ClaimStatus::Paid) {
                    $paidAt = $reviewedAt->copy()->addDays(random_int(1, 10));
                    if ($paidAt->isFuture()) {
                        $paidAt = now()->subDay();
                    }
                }

                match ($status) {
                    ClaimStatus::InfoRequested => $decisionNotes = 'Please upload a clearer proof of payment showing the full supplier banking details.',
                    ClaimStatus::Rejected => $decisionNotes = 'The activity falls outside the approved marketing fund guidelines for this category.',
                    ClaimStatus::Approved => $decisionNotes = 'Approved. Supporting documents verified against the supplier invoice.',
                    ClaimStatus::Paid => $decisionNotes = 'Approved and reimbursed in the latest payment run.',
                    default => null,
                };

                $claim = Claim::query()->create([
                    'reference' => $this->nextReference(),
                    'dealership_id' => $dealership->id,
                    'user_id' => $isDemo ? $demoDealer->id : $dealerUser?->id,
                    'activity_category_id' => $category->id,
                    'title' => $titles[$categorySlug][array_rand($titles[$categorySlug])],
                    'description' => 'Marketing activity delivered on behalf of '.$dealership->name.'. '.fake()->sentence(14),
                    'event_date' => $eventDate,
                    'supplier_name' => $suppliers[array_rand($suppliers)],
                    'supplier_contact' => 'accounts@'.Str::slug($suppliers[array_rand($suppliers)]).'.co.za',
                    'expenditure_cents' => $expenditure,
                    'reimbursement_percentage' => $percentage,
                    'expected_reimbursement_cents' => $expected,
                    'approved_amount_cents' => $approvedAmount,
                    'status' => $status,
                    'decision_notes' => $decisionNotes,
                    'reviewed_by' => $reviewedAt ? $admins[array_rand($admins)]->id : null,
                    'submitted_at' => $submittedAt,
                    'reviewed_at' => $reviewedAt,
                    'paid_at' => $paidAt,
                ]);

                $claim->timestamps = false;
                $claim->forceFill([
                    'created_at' => $submittedAt,
                    'updated_at' => $paidAt ?? $reviewedAt ?? $submittedAt,
                ])->save();

                $this->seedDocuments($claim, $category, $demoDealer);
                $this->seedActivities($claim, $status, $submittedAt, $reviewedAt, $paidAt, $admins);
                $this->seedComments($claim, $status, $dealership, $isDemo, $admins, $demoDealer);
            }
        }
    }

    private function seedDocuments(Claim $claim, ActivityCategory $category, User $uploader): void
    {
        $documentTypes = [ClaimDocument::TYPE_INVOICE, ClaimDocument::TYPE_PROOF_OF_PAYMENT];

        if ($category->requires_photos || random_int(1, 4) === 1) {
            $documentTypes[] = ClaimDocument::TYPE_PHOTO;
        }

        if ($category->requires_screenshot || random_int(1, 5) === 1) {
            $documentTypes[] = ClaimDocument::TYPE_SCREENSHOT;
        }

        $paths = [
            ClaimDocument::TYPE_INVOICE => 'claims/demo/invoice.pdf',
            ClaimDocument::TYPE_PROOF_OF_PAYMENT => 'claims/demo/proof-of-payment.pdf',
            ClaimDocument::TYPE_PHOTO => 'claims/demo/activity-photo.png',
            ClaimDocument::TYPE_SCREENSHOT => 'claims/demo/campaign-screenshot.png',
        ];

        $names = [
            ClaimDocument::TYPE_INVOICE => 'Invoice-'.$claim->reference.'.pdf',
            ClaimDocument::TYPE_PROOF_OF_PAYMENT => 'Proof-of-payment-'.$claim->reference.'.pdf',
            ClaimDocument::TYPE_PHOTO => 'Activity-photo-'.$claim->reference.'.png',
            ClaimDocument::TYPE_SCREENSHOT => 'Campaign-screenshot-'.$claim->reference.'.png',
        ];

        $mimes = [
            ClaimDocument::TYPE_INVOICE => 'application/pdf',
            ClaimDocument::TYPE_PROOF_OF_PAYMENT => 'application/pdf',
            ClaimDocument::TYPE_PHOTO => 'image/png',
            ClaimDocument::TYPE_SCREENSHOT => 'image/png',
        ];

        foreach ($documentTypes as $type) {
            $path = $paths[$type];
            $size = Storage::disk('public')->exists($path) ? Storage::disk('public')->size($path) : 100_000;

            $claim->documents()->create([
                'uploaded_by' => $uploader->id,
                'type' => $type,
                'original_name' => $names[$type],
                'path' => $path,
                'mime_type' => $mimes[$type],
                'size' => $size,
                'created_at' => $claim->submitted_at,
                'updated_at' => $claim->submitted_at,
            ]);
        }
    }

    private function seedActivities(Claim $claim, ClaimStatus $status, $submittedAt, $reviewedAt, $paidAt, array $admins): void
    {
        $this->writeActivity($claim, $claim->user_id, 'claim_submitted', 'Claim submitted for VWSA review with supporting documents.', null, ClaimStatus::Submitted->value, $submittedAt);

        if (in_array($status, [ClaimStatus::UnderReview, ClaimStatus::InfoRequested, ClaimStatus::Approved, ClaimStatus::Rejected, ClaimStatus::Paid], true)) {
            $this->writeActivity($claim, $admins[0]->id, 'status_changed', 'Review started by VWSA.', ClaimStatus::Submitted->value, ClaimStatus::UnderReview->value, $submittedAt->copy()->addHours(8));
        }

        if ($status === ClaimStatus::InfoRequested) {
            $this->writeActivity($claim, $claim->reviewed_by, 'info_requested', 'Additional information requested from the dealership.', ClaimStatus::UnderReview->value, ClaimStatus::InfoRequested->value, $reviewedAt);
        }

        if ($status === ClaimStatus::Approved) {
            $this->writeActivity($claim, $claim->reviewed_by, 'claim_approved', 'Claim approved for reimbursement of '.number_format($claim->approved_amount_cents / 100, 2).' ZAR.', ClaimStatus::UnderReview->value, ClaimStatus::Approved->value, $reviewedAt);
        }

        if ($status === ClaimStatus::Rejected) {
            $this->writeActivity($claim, $claim->reviewed_by, 'claim_rejected', 'Claim rejected: '.$claim->decision_notes, ClaimStatus::UnderReview->value, ClaimStatus::Rejected->value, $reviewedAt);
        }

        if ($status === ClaimStatus::Paid) {
            $this->writeActivity($claim, $claim->reviewed_by, 'claim_approved', 'Claim approved for reimbursement of '.number_format($claim->approved_amount_cents / 100, 2).' ZAR.', ClaimStatus::UnderReview->value, ClaimStatus::Approved->value, $reviewedAt);
            $this->writeActivity($claim, $admins[1]->id, 'reimbursement_paid', 'Reimbursement paid to the dealership.', ClaimStatus::Approved->value, ClaimStatus::Paid->value, $paidAt);
        }
    }

    private function seedComments(Claim $claim, ClaimStatus $status, Dealership $dealership, bool $isDemo, array $admins, User $demoDealer): void
    {
        if ($status === ClaimStatus::InfoRequested) {
            $this->writeComment($claim, $admins[0]->id, $claim->decision_notes, $claim->reviewed_at);
            $this->writeComment($claim, $claim->user_id, 'Thank you, we are sourcing the requested document from the supplier and will upload it shortly.', $claim->reviewed_at?->copy()->addHours(5));
        }

        if ($isDemo && $status === ClaimStatus::Approved) {
            $this->writeComment($claim, $demoDealer->id, 'Thank you for the approval. Please confirm when the reimbursement payment is scheduled.', now()->subDays(2));
            $this->writeComment($claim, $admins[1]->id, 'Approved for the next payment run at month end.', now()->subDay());
        }

        if ($isDemo && $status === ClaimStatus::Paid) {
            $this->writeComment($claim, $demoDealer->id, 'Payment received, thank you. This can be closed from our side.', $claim->paid_at?->copy()->addDay());
        }
    }

    private function writeActivity(Claim $claim, ?int $userId, string $type, string $description, ?string $from, ?string $to, $timestamp): void
    {
        $activity = new ClaimActivity([
            'claim_id' => $claim->id,
            'user_id' => $userId,
            'type' => $type,
            'description' => $description,
            'from_status' => $from,
            'to_status' => $to,
        ]);

        $activity->created_at = $timestamp;
        $activity->updated_at = $timestamp;
        $activity->save();
    }

    private function writeComment(Claim $claim, ?int $userId, ?string $body, $timestamp): void
    {
        if (blank($body)) {
            return;
        }

        $comment = new ClaimComment([
            'claim_id' => $claim->id,
            'user_id' => $userId,
            'body' => $body,
        ]);

        $comment->created_at = $timestamp ?? now();
        $comment->updated_at = $timestamp ?? now();
        $comment->save();
    }

    /**
     * @param  array<int, User>  $admins
     */
    private function seedNotifications(array $admins, User $demoDealer): void
    {
        $recentSubmitted = Claim::query()->where('status', ClaimStatus::Submitted->value)->latest()->first()
            ?? Claim::query()->latest()->first();

        if (! $recentSubmitted) {
            return;
        }

        Notification::send(collect($admins), new ClaimSubmittedNotification($recentSubmitted));

        $demoClaims = Claim::query()->where('dealership_id', $demoDealer->dealership_id)->latest()->limit(6)->get();

        foreach ($demoClaims as $claim) {
            if ($claim->status === ClaimStatus::Submitted) {
                continue;
            }

            $demoDealer->notify(new ClaimStatusChangedNotification($claim, $claim->status, $claim->decision_notes));
        }
    }

    private function nextReference(): string
    {
        $this->referenceCounter++;

        return sprintf('VWSA-%d-%04d', $this->year, $this->referenceCounter);
    }

    private function ensureDemoDocuments(): void
    {
        $disk = Storage::disk('public');
        $disk->makeDirectory('claims/demo');

        if (! $disk->exists('claims/demo/invoice.pdf')) {
            $disk->put('claims/demo/invoice.pdf', $this->buildPdf('TAX INVOICE', 'Invoice for marketing activity', 12500));
        }

        if (! $disk->exists('claims/demo/proof-of-payment.pdf')) {
            $disk->put('claims/demo/proof-of-payment.pdf', $this->buildPdf('PROOF OF PAYMENT', 'Electronic funds transfer confirmation', 12500));
        }

        if (! $disk->exists('claims/demo/activity-photo.png')) {
            $this->buildImage($disk->path('claims/demo/activity-photo.png'), 'ACTIVITY PHOTO', 'Dealer marketing event', [236, 242, 248], [15, 23, 42]);
        }

        if (! $disk->exists('claims/demo/campaign-screenshot.png')) {
            $this->buildImage($disk->path('claims/demo/campaign-screenshot.png'), 'CAMPAIGN SCREENSHOT', 'Digital advertising placement', [24, 24, 27], [250, 250, 250]);
        }
    }

    private function buildPdf(string $heading, string $description, int $amount): string
    {
        $escape = fn (string $text) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);

        $content = "BT\n/F1 20 Tf\n72 780 Td\n(".$escape('VOLKSWAGEN SOUTH AFRICA').") Tj\n"
            ."0 -30 Td\n/F1 16 Tf\n(".$escape($heading).") Tj\n"
            ."0 -40 Td\n/F1 11 Tf\n(".$escape($description).") Tj\n"
            ."0 -22 Td\n(".$escape('VWSA Dealership Marketing Fund').") Tj\n"
            ."0 -22 Td\n(".$escape('Amount: ZAR '.number_format($amount, 2)).") Tj\n"
            ."0 -22 Td\n(".$escape('Reference: VWSA-DEMO-DOCUMENT').") Tj\n"
            ."0 -40 Td\n(".$escape('This is a system-generated demonstration document for the VWSA Marketing Fund platform.').") Tj\nET";

        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
            '<< /Length '.strlen($content)." >>\nstream\n".$content."\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];

        $pdf = "%PDF-1.4\n";
        $offsets = [];

        foreach ($objects as $index => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";

        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";

        return $pdf;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $background
     * @param  array{0: int, 1: int, 2: int}  $foreground
     */
    private function buildImage(string $path, string $heading, string $subheading, array $background, array $foreground): void
    {
        $image = imagecreatetruecolor(1200, 800);
        $bg = imagecolorallocate($image, ...$background);
        $fg = imagecolorallocate($image, ...$foreground);
        $muted = imagecolorallocate($image, ...array_map(fn ($c) => min(255, $c + 90), $foreground));

        imagefilledrectangle($image, 0, 0, 1200, 800, $bg);
        imagefilledrectangle($image, 0, 0, 1200, 14, $fg);
        imagefilledrectangle($image, 80, 120, 132, 172, $fg);

        imagestring($image, 5, 80, 220, strtoupper('VWSA Marketing Fund'), $fg);
        imagestring($image, 5, 80, 280, strtoupper($heading), $fg);
        imagestring($image, 4, 80, 330, $subheading, $muted);
        imagestring($image, 3, 80, 390, 'Demonstration supporting document - not a real invoice or photograph.', $muted);

        for ($line = 0; $line < 5; $line++) {
            imagefilledrectangle($image, 80, 470 + ($line * 40), 1120 - ($line * 90), 482 + ($line * 40), $muted);
        }

        imagepng($image, $path);
        imagedestroy($image);
    }
}
