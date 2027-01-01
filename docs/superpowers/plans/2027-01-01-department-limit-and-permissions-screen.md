# Department limit and permissions screen: implementation plan

**Goal:** A limited staff member reads and writes only their departments' inventory records; the permissions screen
gets the side-list layout.

**Architecture:** `App\Support\DepartmentLimit` answers "what is this person's?" for queries and single records.
`CheckPermission` guards record routes with it. Controllers scope their lists with it.

**Spec:** `docs/superpowers/specs/2027-01-01-department-limit-and-permissions-screen-design.md`

## Global constraints

- `master` in `C:\Users\Mukundhan\Documents\bellevie`; no commit or push until the user asks.
- A held live-update feature is uncommitted in this folder: do not touch its hunks.
- Never change or delete real rows in `bellevie_hotel`; screenshots only from the demo hotel.
- Only one phpunit at a time. Baseline: 11 failures of 1631 (10 `GoogleSheetFetcherTest`, 1 `ClientSheetTest`).
- Not limited (super admin, or tick off) must behave exactly as before.

## Review focus

- Limited with no department: every list empty, never "everything" (an empty id list must not skip a filter).
- A shared order: its other lines and total must not show on the order, list, receive page, report or History.
- A department posted in a form field that is not theirs (any form, including import and bulk upload).
- A record address typed by hand (show, edit, print, attachment, count sheet, bar sheet).
- A reversal of a shared goods-received entry must not show the other department's lines.

## Interfaces (Task 1 produces, all later tasks use)

```php
namespace App\Support;

final class DepartmentLimit
{
    public const PERMISSION = 'inventory_stock.own_departments';

    public static function for(?User $user): self;
    public function active(): bool;
    public function ids(): ?array;                       // null = not limited
    public function has(?int $locationId): bool;         // always true when not limited
    public function only(): ?int;                        // set when limited to exactly one
    public function locations(Collection $all): Collection;   // theirs
    public function places(Collection $all): Collection;      // theirs + stores (what a form may name)
    public function mayUse(?int $locationId): bool;           // theirs or a store

    public function documents(Builder $q): Builder;      // InvDocument they see
    public function orders(Builder $q): Builder;         // InvPurchaseOrder they see
    public function ownedDocuments(Builder $q): Builder; // all of it theirs
    public function ownedOrders(Builder $q): Builder;

    public function sees(InvDocument|InvPurchaseOrder $r): bool;
    public function owns(InvDocument|InvPurchaseOrder $r): bool;
    public function trim(InvDocument|InvPurchaseOrder $r): bool; // drop others' lines, re-total in memory; true if any
    public function allows(string $route, array $parameters): bool; // record guard for CheckPermission
}
```

## Tasks (each: failing test first, run it, implement, run again)

1. **Data and rule.** Migration, `User::departments()`, `DepartmentLimit`, the permission extra, staff save and
   validation. Test `tests/Feature/Inventory/DepartmentLimitTest.php`.
2. **Reading.** Record guard, lists, record pages, stock, items, counts, bar sheet, item search, attachments.
   Test `tests/Feature/Inventory/DepartmentLimitReadTest.php`.
3. **Writing.** Order, entry, count and bar forms; one department filled in, several chosen; receive; imports.
   Test `tests/Feature/Inventory/DepartmentLimitWriteTest.php`.
4. **Totals elsewhere.** Reports, downloads, suppliers, badges, dashboard, History, setup lists.
   Test `tests/Feature/Inventory/DepartmentLimitReportTest.php`.
5. **Permissions screen.** Layout A with the department box. Test `tests/Feature/Admin/StaffPermissionScreenTest.php`.
6. **Suite and browser** (demo hotel, port 8899).
7. **Help guide, screenshots, `AGENTS.md`.**
8. **Independent review** of the whole change.
