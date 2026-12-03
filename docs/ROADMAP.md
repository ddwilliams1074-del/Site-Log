# Roadmap: from Site Log to a full field-service app

Site Log 2.0 is the base: sign-in, jobs, staged task lists, and photos/files per task. The pieces below are added one module at a time, in this order. Each module is:

- a numbered migration in `app/migrations/`
- an entry in `app/src/Resources.php`, which gives it a full API with no extra PHP
- a screen in `public/`

Special logic gets its own route in `public/api/index.php`. Examples are PDF quotes, payments and emails.

## Already in place

| Piece | Status |
|---|---|
| Logins with roles (owner, admin, member) | Done, with a Team screen to add, turn off, reset and delete logins (2.1). |
| Companies (organizations) | Done (2.1). Every record belongs to a company; billing columns (`plan`, `status`, `seat_limit`, Stripe ids) are ready. |
| Job types | Done (2.1). 10 built-in types in `app/templates/`, saved custom types, stage builder in the New job box. |
| Delete a job | Done (2.1). Removes its tasks, photos and unused files. |
| Confirmation boxes | Done (2.2). One message box for every confirm (red Delete button), result (OK) and upload ("please wait", then "Upload completed"). |
| Clients table and `jobs.clientId` | Database and API done. No screen yet. |
| Stored files reusable by any feature | Done (`files` table). |
| Phone install (home-screen app) | Done. |

## Phase 1: Team and clients

- **Paid sign-up (Stripe).** Public sign-up creates a new company; Stripe Checkout and webhooks set `plan`, `status` and `seat_limit`.
- **Clients screen.** Name, company, phone, email, address and notes. Pick a client when creating a job.
- **Assign tasks to a person.** Add an `assigneeId` field on tasks, plus a "My tasks" filter.
- **Activity log.** Who did what and when: task done, photo added, file deleted.

## Phase 2: Quotes

- Quote with line items (description, quantity, unit price, GST), and optional items the client can tick.
- Saved line items and price book.
- PDF quote with your logo.
- Send by email with a link. The client approves online with a typed signature. An approved quote turns into a job.

## Phase 3: Scheduling

- Visits on a job: date, time, crew.
- Calendar screen by day, week and month, plus a list view for the phone.
- Recurring visits.
- Reminder emails or texts to the client before a visit.

## Phase 4: Time and costs

- Clock in and out per visit. Timesheets per person, with export to CSV.
- Expenses and receipts on a job, with photos of receipts.
- Job costing: quoted against actual labour and materials.

## Phase 5: Invoices and payments

- Invoice from a job or an approved quote. Deposits and progress billing.
- PDF invoice and emailed link.
- Online card payment (Stripe) and recorded e-transfer or cheque payments.
- Overdue reminders.
- Export to QuickBooks or CSV.

## Phase 6: Client hub and requests

- Client portal: see quotes, approve, pay invoices, and see job photos you choose to share.
- Online request form for your website, which creates a request you can turn into a quote.

## Phase 7: Reports and polish

- Revenue, outstanding invoices, job profitability, and time by person.
- Offline mode for the phone, which queues changes with no signal and syncs later.
- Push notifications.

## Notes for building

- **SQLite.** It handles a small team and years of jobs on shared hosting. If it ever outgrows that, the PDO layer lets the app move to MySQL (included with Hostinger) with a migration script.
- **Migrations.** Never edit a migration that has already run. Add a new numbered file instead.
- **Deploys.** Keep the API backwards compatible within a deploy. Phones with the page open poll every 15 seconds.
