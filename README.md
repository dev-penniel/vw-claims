# VWSA Marketing Fund

A demonstration platform for Volkswagen South Africa dealership marketing fund claims. Dealerships submit
campaign spend with proof documents, VWSA administrators review and decide on reimbursement, and every
financial or status change is written to an audit trail.

Built with Laravel, Livewire 4, Alpine.js and Tailwind CSS.

## Getting started

```bash
composer install
npm install

cp .env.example .env
php artisan key:generate

php artisan migrate:fresh --seed
npm run dev
```

Serve the application with Herd, `php artisan serve`, or `composer dev` (which also starts the queue
listener and Vite).

Seeding takes about a minute because it creates 120 dealerships, their users, twelve months of budget
allocations, and several hundred claims with documents.

## Demo accounts

| Environment | Email               | Password   | Notes                                    |
| ----------- | ------------------- | ---------- | ---------------------------------------- |
| Admin       | `admin@vwsa.co.za`  | `password` | VWSA Marketing Fund administrator        |
| Admin       | `pieter@vwsa.co.za` | `password` | Dealer marketing manager                 |
| Dealership  | `dealer@vwsa.co.za` | `password` | Sandton Volkswagen, R100 000 allocation  |

Every seeded dealership has an account at `<dealer-slug>@vwsa.co.za` using the same password.

The login screen has a quick-fill panel for the admin and dealership demo accounts.

## What is included

**Administration portal**

- Dashboard with fund position, review queue, status mix and recent activity.
- Claims register with status tabs, search, dealership/category/year filters and CSV export.
- Claim review screen with documents, discussion, audit trail, approve, reject, request information
  and mark reimbursed.
- 120 dealerships with budgets, utilisation, claim history and reimbursement records.
- Activity categories with per-category reimbursement percentages, submission windows and required
  documents.
- Reports (spend by category, region and status), CSV exports and printable claim records.
- Programme settings for financial defaults and demo accounts.

**Dealership portal**

- Dashboard with annual allocation, committed spend, reimbursements and claim progress.
- Claim submission with category-driven document requirements, supplier and expenditure details.
- Claim tracking, information-request responses, discussion, document downloads and history export.
- Dealerships only ever see their own claims and documents.

**Workflow rules**

- Submission validates required documents for the selected category and the submission window.
- Duplicate detection blocks the same dealership, supplier, amount and activity date.
- Reimbursement is calculated from the category percentage and snapshotted on the claim.
- Approval cannot exceed the expected reimbursement; rejections and information requests require a reason.
- Status and financial changes write claim activity records and notify the relevant users.

## Testing

```bash
php artisan test
```

The suite covers authentication and role separation, dealership scoping, the full claim lifecycle,
budget calculations, CSV exports and smoke coverage of every admin and dealership page.
