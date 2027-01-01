<?php
namespace App\Support;

/**
 * Admin permission registry.
 *
 * Every admin route is mapped to a module + action (view / create / edit / delete).
 * Super admins bypass all checks; staff need the matching permission in users.permissions.
 *
 * When you add a new admin route, make sure its name matches one of the module
 * route prefixes below (or add it to ALWAYS_ALLOWED) — unmapped routes are denied to staff.
 */
class Permissions
{
    public const ACTIONS = [
        'view'   => 'View',
        'create' => 'Create',
        'edit'   => 'Edit',
        'delete' => 'Delete',
        'history' => 'History',
    ];

    /**
     * Extra, module-specific permissions shown under the module in the staff matrix.
     * module => [action => [label, hint]]
     */
    public const EXTRAS = [
        'bookings' => [
            'stats'  => ['label' => 'See booking figures', 'hint' => 'Arrivals, in-house, pending and revenue figures at the top of the bookings list.'],
            'export' => ['label' => 'Export CSV',          'hint' => 'Download the bookings list (with guest contact details) as a spreadsheet.'],
            'cancel' => ['label' => 'Cancel bookings',     'hint' => 'Mark a booking as Cancelled. Without it, staff can still mark a no-show (with a reason).'],
            'dates'          => ['label' => 'Change stay dates',     'hint' => 'Change check-in and check-out on a booking. The room must be free; the super admin is told about every change.'],
            'room'           => ['label' => 'Change a person\'s room', 'hint' => 'Move a person on a booking to another room. The room must be free; the rate follows the new room and the super admin is told about every change.'],
            'price'          => ['label' => 'Change room price',     'hint' => 'Change the nightly rate on a booking. The super admin is told about every change.'],
            'tax_exempt'     => ['label' => 'Mark stays tax exempt',  'hint' => 'Take the tax off a stay billed to a company that has its exemption certificate on file. The super admin is told about the change in amount.'],
            'invoice_create' => ['label' => 'Generate invoices',    'hint' => 'Issue the invoice after check-out. The booking is then locked.'],
            'invoice_print'  => ['label' => 'Open / print invoices', 'hint' => 'Open an issued invoice, to print or save it as PDF.'],
            'invoice_delete' => ['label' => 'Delete invoices',       'hint' => 'Delete an issued invoice, which unlocks the booking for changes.'],
            'payment_record' => ['label' => 'Record payments',       'hint' => 'Add a payment (amount, method, its details and the proof) to a booking, also after it is invoiced.'],
            'payment_proof'  => ['label' => 'Open payment proofs',   'hint' => 'Open the receipt, cheque or transfer slip attached to a payment.'],
            'payment_proof_required' => ['label' => 'Require proof of payment', 'hint' => 'Ticked: this person must attach the proof (receipt, cheque or transfer slip) to every payment they record on a booking, whatever the method. Not ticked: the proof is optional for them. A super admin is never forced.'],
            'payment_edit'   => ['label' => 'Edit payments',         'hint' => 'Correct a recorded payment: amount, date, method, its details and the proof. History keeps the old and new values. Opt-in (on an invoiced booking: super admin only).'],
            'payment_delete' => ['label' => 'Delete payments',       'hint' => 'Remove a payment recorded by mistake (on an invoiced booking: super admin only).'],
            'payment_refund' => ['label' => 'Mark refunded',         'hint' => 'Mark a booking\'s payment as refunded, or clear it.'],
        ],
        'sheet' => [
            'status'         => ['label' => 'Change room status',        'hint' => 'For a guest already on the sheet: check in, check out, undo a check-out, and set a status label from the Rooms status menu. Checking a NEW guest into a room is the Create button above.'],
            'charges'        => ['label' => 'Add and remove charges',    'hint' => 'Add or remove restaurant, laundry and other charges on a guest.'],
            'factures'       => ['label' => 'Add and remove factures',   'hint' => 'Add or remove the official receipt (facture) numbers against a guest.'],
            'payments'       => ['label' => 'Record payments',           'hint' => 'Record money received against a guest (with its proof), and open the proofs.'],
            'payment_proof_required' => ['label' => 'Require proof of payment', 'hint' => 'Ticked: this person must attach the proof (receipt, cheque or transfer slip) to every payment they record on the Daily Sheet (a guest, Quick Pay or a company payment), whatever the method. Not ticked: the proof is optional for them. A super admin is never forced.'],
            'payment_edit'   => ['label' => 'Edit payments',             'hint' => 'Correct a recorded guest payment: amount, date, method, its details and the proof. History keeps the old and new values. Not for refunds. Opt-in.'],
            'payment_delete' => ['label' => 'Delete payments',           'hint' => 'Remove a guest payment that was recorded by mistake.'],
            'refund'         => ['label' => 'Refund payments',           'hint' => 'Pay money back to a guest: pick the REFUND status on the Payment status menu of the Daily Sheet, choose the payments, the amount and the reason. Opt-in, not part of Record payments. Without this the REFUND status is greyed out.'],
            'payment_split'  => ['label' => 'Split payments between rooms', 'hint' => 'Share one payment between several rooms, e.g. room 101 paid 850 and 50 of it belongs to room 202: while recording a payment ("Share with other rooms") and afterwards from the Split button of a payment line. It stays one payment with one voucher.'],
            'move'           => ['label' => 'Move a guest to another room', 'hint' => 'Move a guest who is staying to another room, in any building or floor. The stay continues; the old room becomes free and the reason is kept.'],
            'move_keep'      => ['label' => 'Choose which record to keep when moving onto an occupied room', 'hint' => 'In the Move form, a room held by a DIFFERENT guest can be picked: tick Force and choose whose record is kept. The other guest\'s record is DELETED (its charges, payments, factures and notes are carried over to the record kept) and this cannot be undone. Without it, staff can only move onto a free room or merge a guest who is already there (same name, company and arrival date). Needs "Move a guest to another room" as well. The Duplicate guests list stays super admin only.'],
            'history_export' => ['label' => 'Download room history (CSV)', 'hint' => 'The CSV button on a room\'s history page (the page itself needs History).'],
            'kpi_rooms'      => ['label' => 'See the room counts',       'hint' => 'The strip at the top of the sheet: rooms occupied, check-ins and check-outs.'],
            'map_amounts'    => ['label' => 'See amounts on the floor map', 'hint' => 'The amount still due shown on each room of the floor map (and in its tooltip). Without this the map shows only the room status.'],
            'kpi_money'      => ['label' => 'See billed, paid and due',  'hint' => 'The totals at the top of the sheet: billed, paid and still due. Without this the money totals are not shown.'],
            'sync'           => ['label' => 'Use the Sync icon',         'hint' => 'Show the Sync icon beside the date. Pressing it re-reads the Google Sheet right now and ends any sync that is stuck. Without this the icon is not shown.'],
            'edit_company'   => ['label' => 'Change or remove a guest\'s company', 'hint' => 'In Edit stay details, change a stay\'s company or set it back to Individual. Without this, staff can still add a company to a guest who has none, but cannot change or clear one that is already set. Edit (above) is still needed to open the form.'],
            'edit_checkout'  => ['label' => 'Edit checked-out guest details', 'hint' => 'On a room\'s History page, correct a guest who has already left: check-in date, check-out date, number of days and total. Days follow the dates; a new total changes the daily rate, so dates, days, rate and total always agree. Not possible once the stay is on an invoice.'],
            'send_row'       => ['label' => 'Send a guest to the Google Sheet', 'hint' => 'The Send button on a guest\'s row: writes that guest\'s whole row to the Google Sheet right now and REPLACES what the sheet shows for that room (the sheet\'s own formulas and blocked rooms are never touched). Only shown while sending is Preview or On. Without this the button is not shown.'],
            'handover'       => ['label' => 'Print the hand-over list',  'hint' => 'The Hand over button on today\'s Daily Sheet, with two lists to print: Restaurant (the guests in the house and those arriving today, with their pax per building; staff can untick rooms) and Housekeeping (every room as CLIENT, EMPTY or CHECK OUT, per building). Both print with the staff member\'s name and a signature line. Every print is kept in History and in the list of past hand-overs. Without it the button is not shown.'],
            'door_cards'     => ['label' => 'See Door cards',            'hint' => 'The Door cards page and its button on today\'s Daily Sheet: the key cards BTLock (the door-lock program) says are live, compared with the guests on the sheet. It warns when a card works longer than the guest stays, a room has a card but no guest, or a guest has no card. It only looks; nothing here can open, close or change a card. Without it the button and page are not shown.'],
            'door_cards_settings' => ['label' => 'Set up Door cards',    'hint' => 'On the Door cards page: make or revoke the reader\'s sign-in token, press Start integration, check and confirm the matching of BTLock\'s doors to rooms, press Go live, and set the grace minutes, the silent-reader time and the shared BTLock logins. Needs "See Door cards" as well.'],
            'door_cards_master' => ['label' => 'See master cards',       'hint' => 'The Master cards tab of the Door cards page: the cards that are not tied to one room (a master, staff, floor or emergency card): their number, type, the doors they open, when and by which BTLock login they were made or switched off, and a short list of recent changes. It only looks. Not given to anyone until ticked (the super admin always sees it). Needs "See Door cards" as well.'],
            'sync_warnings'  => ['label' => 'See removed-row warnings',  'hint' => 'The amber warning on the sheet (and the Dashboard attention list) about guests whose row was removed from the Google Sheet without check-out information. Without this it is not shown. Its Moved button needs "Move a guest to another room" and Dealt with needs "Change room status".'],
        ],
        'sheet_companies' => [
            'payments'       => ['label' => 'Record company payments',   'hint' => 'Record one payment from a company and spread it over its stays, and open the proofs.'],
            'payment_edit'   => ['label' => 'Edit company payments',     'hint' => 'Correct a recorded company payment: amount, date, method, proof and how it is spread over the stays. History keeps the old and new values. Opt-in.'],
            'payment_delete' => ['label' => 'Delete company payments',   'hint' => 'Remove a company payment; it is taken off every stay it covered.'],
            'export'         => ['label' => 'Export to CSV',             'hint' => 'Download the company list or one company\'s statement as a spreadsheet.'],
            'print'          => ['label' => 'Print statements',          'hint' => 'The Print button on a company\'s statement: prints the stays the page shows for the filters picked (status, search, building, period, arrival dates, "As of"), with the staff member\'s name and the date. Every print is kept in the "Printed statements" list on that page (who, when, the filters, the totals) and in History. Without it the button and the list are not shown.'],
        ],
        'sheet_audit' => [
            'insights' => ['label' => 'See insights and trends',       'hint' => 'The Insights tab: occupancy, ADR, RevPAR, revenue, collections, outstanding and payment methods over a period.'],
            'review'   => ['label' => 'Sign off a day',                'hint' => 'Mark a closed day as reviewed (who checked it and when).'],
            'schedule' => ['label' => 'Change the automatic close',    'hint' => 'Switch the automatic close on or off and choose its time and time zone.'],
            'export'   => ['label' => 'Export to CSV',                 'hint' => 'Download a closed day or the list of closes as a spreadsheet.'],
        ],
        'sheet_shifts' => [
            'all'   => ['label' => 'See every shift and day totals', 'hint' => 'Every shift close, what each shift collected per day, and the shifts on a closed day. Without it a person sees only their own closes.'],
            'setup' => ['label' => 'Change the shifts',              'hint' => 'Name the shifts (for example Day, Night), in the order they happen.'],
        ],
        'analytics_sheet' => [
            'export' => ['label' => 'Download CSV', 'hint' => 'Download the filtered Daily Sheet report as a spreadsheet.'],
        ],
        'sheet_data' => [
            'import'         => ['label' => 'Load the Excel sheet',      'hint' => 'Upload the client\'s Excel workbook and load its buildings, floors, rooms and guests into the sheet.'],
            'remove_seeded'  => ['label' => 'Remove loaded Excel data',  'hint' => 'Delete everything that was loaded from the Excel workbook (anything staff added afterwards is kept).'],
            'sync'           => ['label' => 'Sync the Google Sheet now', 'hint' => 'Run the Google Sheet sync on the spot, and confirm a run the safety guard stopped.'],
            'connect'        => ['label' => 'Connect the Google Sheet',  'hint' => 'Choose which Google Sheet is followed and switch automatic syncing on or off.'],
        ],
        'transactions' => [
            'export' => ['label' => 'Export CSV', 'hint' => 'Download the filtered transactions as a spreadsheet.'],
        ],
        'invoices' => [
            'print'            => ['label' => 'Open / download collated and guest invoices', 'hint' => 'Open a collated or daily-sheet guest invoice to print it, or download its PDF.'],
            'stay_create'      => ['label' => 'Invoice daily-sheet guests', 'hint' => 'New invoice in a guest\'s panel on the Daily Sheet: their room days and charges that are not invoiced yet.'],
            'collate'          => ['label' => 'Generate collated invoices', 'hint' => 'Bill a company once for a period: its queued stays, or all its stays.'],
            'normalisee'       => ['label' => 'Send to Normalisée', 'hint' => 'Open the DGI Normalisée site and record the official invoice number on a booking or an invoice that has none.'],
            'normalisee_amend' => ['label' => 'Amend Normalisée numbers', 'hint' => 'Change a Normalisée number that was already recorded. Every change is kept in History.'],
            'export'           => ['label' => 'Export CSV', 'hint' => 'Download the filtered invoices list as a spreadsheet.'],
            'email'            => ['label' => 'Email invoices', 'hint' => 'Send a booking invoice to the guest, or a collated invoice to the company, as a PDF attachment.'],
        ],
        'guests' => [
            'copy_text' => ['label' => 'Copy, print & screenshot', 'hint' => 'Select, copy, right-click and print admin pages, and use screenshot shortcuts, other tabs and developer tools without the page blurring. Without it (per Settings → Security) text can\'t be selected or copied outside form fields, admin pages can\'t be printed (proformas and invoices still can) and the page blurs on screenshot shortcuts, when it is not the active tab and while developer tools are open.'],
            'see_contacts' => ['label' => 'See emails & phone numbers', 'hint' => 'Full guest and client emails and phone numbers everywhere: leads, bookings, calendar, guests, conference inquiries, reviews, History and exports. Without it they are masked (f•••••@path.org, ••••••• 012) and call / email links are hidden; search still finds them. Printed proformas and invoices keep the full details.'],
        ],
        'documents' => [
            'send'     => ['label' => 'Send for signature', 'hint' => 'Email the signing link (with its 6-digit code), email the PDF as an attachment, resend and cancel requests.'],
            'record'   => ['label' => 'Record signed copies', 'hint' => 'Upload a copy signed on paper (returned by email or signed at the office), which marks the document signed.'],
            'download' => ['label' => 'Download signed PDFs', 'hint' => 'Download the signed PDF or the signed paper copy.'],
            'attach'   => ['label' => 'Attach to leads', 'hint' => 'On the lead page: add an existing document to the lead. Moving one that is on another lead also needs "Remove from leads".'],
            'detach'   => ['label' => 'Remove from leads', 'hint' => 'On the lead page: remove a document from the lead (the document itself is kept).'],
        ],
        'leads' => [
            'view_all' => ['label' => 'See all leads',   'hint' => 'Without this, staff only see leads assigned to them and unassigned leads.'],
            'assign'   => ['label' => 'Assign to staff', 'hint' => 'Change who a lead is assigned to. Anyone can still take an unassigned lead for themselves.'],
            'proforma_create' => ['label' => 'Generate proformas', 'hint' => 'Issue a proforma from the lead\'s requirements (this locks that requirement version).'],
            'proforma_print'  => ['label' => 'Open / print proformas', 'hint' => 'Open a proforma that was issued, to print or save it as PDF.'],
            'proforma_delete' => ['label' => 'Delete proformas', 'hint' => 'Delete an issued proforma. Deleting the last one of a requirement version unlocks it again.'],
            'invoice_create'  => ['label' => 'Generate invoices', 'hint' => 'Issue the invoice of a confirmed lead that has no booking, from its latest proforma.'],
            'invoice_print'   => ['label' => 'Open / download invoices', 'hint' => 'Open a lead invoice, print it or download its PDF.'],
            'invoice_delete'  => ['label' => 'Delete invoices', 'hint' => 'Delete a lead invoice so a new one can be issued. The number is not reused.'],
            'payment_record'  => ['label' => 'Record payments', 'hint' => 'Record a payment (amount, method, its details and the proof) against a lead\'s proforma or invoice, also after it is invoiced.'],
            'payment_proof'   => ['label' => 'Open payment proofs', 'hint' => 'Open the receipt, cheque or transfer slip attached to a lead\'s payment.'],
            'payment_proof_required' => ['label' => 'Require proof of payment', 'hint' => 'Ticked: this person must attach the proof (receipt, cheque or transfer slip) to every payment they record on a lead, whatever the method. Not ticked: the proof is optional for them. A super admin is never forced.'],
            'proposal_record' => ['label' => 'Record service proposals', 'hint' => 'On the lead\'s Proposal tab: record a proposal sent by email or delivered by hand, change an emailed proposal\'s status (Sent / Opened / Awaiting feedback), edit and delete those records. Not given to anyone until ticked. Everyone who can open the lead can see the tab.'],
            'proposal_file'   => ['label' => 'Open proposal files', 'hint' => 'Open the attachments of an emailed proposal and the signed proof of receipt of a delivery. Not given to anyone until ticked.'],
            'payment_edit'    => ['label' => 'Edit payments',   'hint' => 'Correct a payment recorded on a lead: amount, date, method, its details and the proof. History keeps the old and new values. Opt-in (on an invoiced lead: super admin only).'],
            'payment_delete'  => ['label' => 'Delete payments', 'hint' => 'Remove a payment recorded on a lead by mistake (on an invoiced lead: super admin only).'],
        ],
        'companies' => [
            'financial_status' => ['label' => 'Set client financial status', 'hint' => 'On a company\'s account page: mark the client Up to date, Minor delay or Dispute / credit hold. Everyone who can open the page sees the status. Not given to anyone until ticked (the super admin always can).'],
        ],
        'settings' => [
            'rate_types' => ['label' => 'Manage rate types', 'hint' => 'Settings → Leads & Analytics → Rate types: add, rename and delete the discounts a proposal is offered at (Public rate, Corporate rate −15%…) and say which organization types each one is suggested for. Not given to anyone until ticked (the super admin always can). Needs "View" on Settings and the Leads & Analytics section below as well.'],
        ],
        // One View tick per section of Settings (Statuses has its own rows below). Not given to anyone until ticked.
        'settings_sections' => [
            'general'    => ['label' => 'General',          'hint' => 'Hotel name, tagline, address, phone, email and map.'],
            'appearance' => ['label' => 'Appearance',       'hint' => 'Logo, brand colour and the featured room price.'],
            'social'     => ['label' => 'Social Media',     'hint' => 'Facebook, Instagram and X links.'],
            'pricing'    => ['label' => 'Pricing',          'hint' => 'Currency, tax and VAT label, check-in and check-out times.'],
            'payments'   => ['label' => 'Payments',         'hint' => 'The hotel\'s bank accounts and the Normalisée site.'],
            'invoices'   => ['label' => 'Invoices',         'hint' => 'How invoice numbers are written and counted.'],
            'bookings'   => ['label' => 'Bookings',         'hint' => 'The reasons offered when a booking is marked no-show.'],
            'documents'  => ['label' => 'Documents',        'hint' => 'How long signing links last and the document categories.'],
            'leads'      => ['label' => 'Leads & Analytics', 'hint' => 'Lead alert email, PAN, service charge, proforma bank details and terms, visitor analytics and the rate types card.'],
            'email'      => ['label' => 'Email / SMTP',     'hint' => 'Mail accounts, the enquiry address and the copy sent to everyone.'],
            'security'   => ['label' => 'Security',         'hint' => 'reCAPTCHA, two-factor sign-in and copy / screenshot protection.'],
        ],
        'inventory_stock' => [
            'see_costs' => ['label' => 'See costs', 'hint' => 'Average cost, stock value and cost % everywhere in Inventory, including exports.'],
            'own_departments' => ['label' => 'Only their own departments', 'hint' => 'Ticked: in Inventory this person sees only the records of the departments chosen below, and can order or enter stock only for them. Not ticked: they see every department. A super admin is never limited.'],
            'negative'  => ['label' => 'Post below zero', 'hint' => 'Post entries even when a location doesn\'t have enough stock. Ticked explicitly, even for a super admin.'],
        ],
        'inventory_entries' => [
            'new_issue'         => ['label' => 'New: Issue to a department', 'hint' => 'Also needs Create under Issues & transfers.'],
            'new_transfer'      => ['label' => 'New: Transfer between locations', 'hint' => 'Also needs Create under Issues & transfers.'],
            'new_wastage'       => ['label' => 'New: Wastage', 'hint' => 'Also needs Create under Wastage & complimentary.'],
            'new_complimentary' => ['label' => 'New: Complimentary / staff meal', 'hint' => 'Also needs Create under Wastage & complimentary.'],
            'new_po'            => ['label' => 'New: Purchase order', 'hint' => 'Also needs Create under Purchase orders & suppliers.'],
            'new_direct'        => ['label' => 'New: Direct purchase (no PO)', 'hint' => 'Also needs "Direct purchase" under Purchase orders & suppliers.'],
            'new_return'        => ['label' => 'New: Return to supplier', 'hint' => 'Also needs "Direct purchase" under Purchase orders & suppliers.'],
            'new_count'         => ['label' => 'New: Stock count', 'hint' => 'Also needs Create under Counts & bar sheets.'],
            'new_bar_sheet'     => ['label' => 'New: Bar closing sheet', 'hint' => 'Fill in and save the bar sheet. Also needs Edit under Counts & bar sheets.'],
            'new_opening'       => ['label' => 'New: Opening stock', 'hint' => 'Also needs Edit under Inventory setup.'],
        ],
        'inventory_items' => [
            'edit_units' => ['label' => 'Edit units', 'hint' => 'The "Edit units" button and changing units straight in the Items list. Converting g/kg or ml/l stays super admin only.'],
        ],
        'inventory_purchases' => [
            'po_approve'      => ['label' => 'Approve purchase orders', 'hint' => 'Approve or reject purchase orders above the approval limit (Inventory › Setup).'],
            'receive'         => ['label' => 'Receive goods', 'hint' => 'Post goods received against a purchase order, and post purchase returns.'],
            'direct_purchase' => ['label' => 'Direct purchase', 'hint' => 'Receive goods without a purchase order (market or cash buys).'],
            'supplier_merge'  => ['label' => 'Merge suppliers', 'hint' => 'Turn two records of one supplier into one. It cannot be undone.'],
            'supplier_spend'    => ['label' => 'Supplier insight: spend', 'hint' => 'On the supplier page: spend this month and over 12 months, open orders and the monthly chart.'],
            'supplier_delivery' => ['label' => 'Supplier insight: delivery', 'hint' => 'On the supplier page: average lead time, on-time deliveries, fill rate and rejected goods.'],
            'supplier_prices'   => ['label' => 'Supplier insight: price changes', 'hint' => 'On the supplier page: the items bought most, with the last and previous price.'],
            'supplier_orders'   => ['label' => 'Supplier insight: recent orders', 'hint' => 'On the supplier page: the last 5 purchase orders with their status and total.'],
        ],
        'inventory_issues' => [
            'post' => ['label' => 'Post issues', 'hint' => 'Without it, issues and transfers stay as drafts for the store to post.'],
        ],
        'inventory_wastage' => [
            'post'    => ['label' => 'Post wastage', 'hint' => 'Post wastage and complimentary entries up to the approval limit.'],
            'approve' => ['label' => 'Approve wastage', 'hint' => 'Approve entries above the wastage approval limit (Inventory › Setup).'],
        ],
        'inventory_counts' => [
            'post'         => ['label' => 'Post counts', 'hint' => 'Post stock counts and bar closing sheets, which adjust stock.'],
            'see_expected' => ['label' => 'See expected quantities', 'hint' => 'Without it, count sheets are blind (they don\'t show what the system expects).'],
        ],
        'inventory_reports' => [
            'export' => ['label' => 'Export reports', 'hint' => 'Download inventory reports as CSV.'],
        ],
        'engineering' => [
            'report'    => ['label' => 'Report a problem', 'hint' => 'Send Engineering a problem, with photos. This tick works on its own: it does not open the work list or the machines and shows no costs. For the front desk. Not given to anyone until ticked (the super admin always can).'],
            'see_costs' => ['label' => 'See costs',        'hint' => 'What machines and parts cost, and what repairs cost.'],
            'setup'     => ['label' => 'Engineering setup', 'hint' => 'The list of faults, how early warranties and regular checks are warned about, and who is emailed about new problems.'],
        ],
    ];

    /** Extras that work without the module's View: ticking one does not tick View with it. */
    public const STANDALONE = ['engineering.report', DepartmentLimit::PERMISSION];

    /** Extras (by name) that take something away rather than give it: "Everything", "View only" and "Full" leave them as they are. */
    public const RESTRICTIONS = ['payment_proof_required', 'own_departments'];

    /** Extras that only count together with a permission of another row: "module.extra" => [module, action]. */
    public const EXTRA_NEEDS = [
        'inventory_entries.new_issue'         => ['inventory_issues', 'create'],
        'inventory_entries.new_transfer'      => ['inventory_issues', 'create'],
        'inventory_entries.new_wastage'       => ['inventory_wastage', 'create'],
        'inventory_entries.new_complimentary' => ['inventory_wastage', 'create'],
        'inventory_entries.new_po'            => ['inventory_purchases', 'create'],
        'inventory_entries.new_direct'        => ['inventory_purchases', 'direct_purchase'],
        'inventory_entries.new_return'        => ['inventory_purchases', 'direct_purchase'],
        'inventory_entries.new_count'         => ['inventory_counts', 'create'],
        'inventory_entries.new_bar_sheet'     => ['inventory_counts', 'edit'],
        'inventory_entries.new_opening'       => ['inventory_setup', 'edit'],
    ];

    /** Routes that start a new stock entry => the "New: …" ticks of which at least one is needed. */
    private const ENTRY_ROUTES = [
        'admin.inventory.issues.create'          => ['new_issue', 'new_transfer'],
        'admin.inventory.issues.store'           => ['new_issue', 'new_transfer'],
        'admin.inventory.wastage.create'         => ['new_wastage', 'new_complimentary'],
        'admin.inventory.wastage.store'          => ['new_wastage', 'new_complimentary'],
        'admin.inventory.purchases.create'       => ['new_direct', 'new_return'],
        'admin.inventory.purchases.store'        => ['new_direct', 'new_return'],
        'admin.inventory.purchase-orders.create' => ['new_po'],
        'admin.inventory.purchase-orders.store'  => ['new_po'],
        'admin.inventory.reorder.store'          => ['new_po'],
        'admin.inventory.counts.create'          => ['new_count'],
        'admin.inventory.counts.store'           => ['new_count'],
        'admin.inventory.bar-sheet.update'       => ['new_bar_sheet'],
        'admin.inventory.opening.create'         => ['new_opening'],
        'admin.inventory.opening.store'          => ['new_opening'],
    ];

    /** Stock entry type => its "New: …" tick. */
    public const ENTRY_TICKS = [
        'issue' => 'new_issue', 'transfer' => 'new_transfer', 'wastage' => 'new_wastage', 'complimentary' => 'new_complimentary',
        'purchase' => 'new_direct', 'purchase_return' => 'new_return', 'opening' => 'new_opening',
    ];

    public static function entryTicksFor(string $route): array
    {
        return self::ENTRY_ROUTES[$route] ?? [];
    }

    /** Read-only "History" permission every module gets in addition to its own actions. */
    public const HISTORY = 'history';

    private const CRUD = ['view', 'create', 'edit', 'delete'];

    /** group => [module key => [label, actions, route prefixes / exact names]] */
    public const MODULES = [
        'General' => [
            'dashboard'  => ['label' => 'Dashboard', 'hint' => 'The overview page. Each block also needs the permission of its own section (money needs Transactions, and so on)', 'actions' => ['view'], 'routes' => ['admin.dashboard'], 'no_history' => true],
        ],
        'Rooms' => [
            'rooms'      => ['label' => 'Rooms',             'actions' => self::CRUD, 'routes' => ['admin.rooms.']],
            'room_types' => ['label' => 'Room Types',        'actions' => self::CRUD, 'routes' => ['admin.room-types.']],
            'amenities'  => ['label' => 'Amenities',         'actions' => self::CRUD, 'routes' => ['admin.amenities.']],
            'pricing'    => ['label' => 'Pricing Optimizer', 'actions' => ['view', 'edit'], 'routes' => ['admin.pricing.']],
            'reviews'    => ['label' => 'Guest Reviews',     'actions' => ['view', 'edit', 'delete'], 'routes' => ['admin.reviews.']],
        ],
        'Reservations' => [
            'bookings'   => ['label' => 'Bookings & Calendar', 'actions' => self::CRUD, 'routes' => ['admin.bookings.']],
            'transactions' => ['label' => 'Transactions', 'hint' => 'Every payment recorded in the system (bookings, leads, daily sheet guests and companies) in one list. Read-only: opening or deleting a payment happens where it was recorded.', 'actions' => ['view'], 'routes' => ['admin.transactions.']],
            'invoices'   => ['label' => 'Invoices', 'hint' => 'Every invoice (internal, Normalisée, collated, guest stay), its insights and the collate action', 'actions' => ['view', 'delete'], 'routes' => ['admin.invoices.']],
        ],
        'Client Sheet' => [
            'sheet'           => ['label' => 'Daily Sheet',          'hint' => 'Who is in which room. Create = check a new guest into a room (the Check in button); Edit = change a stay\'s details; Delete = remove a stay', 'history_hint' => 'also opens Room history (everyone who stayed in a room) and the Google Sheet changes shown on a guest and a room', 'actions' => self::CRUD, 'routes' => ['admin.sheet.']],
            'sheet_companies' => ['label' => 'Company Statements',   'hint' => 'What each company owes, its statement, and settling it', 'actions' => ['view'], 'routes' => ['admin.sheet.companies.']],
            'sheet_setup'     => ['label' => 'Buildings & Rooms',    'hint' => 'Buildings, floors, rooms and room tags used by the Daily Sheet', 'actions' => self::CRUD, 'routes' => ['admin.sheet-setup.buildings.index', 'admin.sheet-setup.']],
            'sheet_audit'     => ['label' => 'Day Close',            'hint' => 'The night audit: each day is frozen and compared with the day before. Create = close a day by hand; Edit = note, re-take or reopen a day; Delete = delete a close', 'actions' => self::CRUD, 'routes' => ['admin.sheet-audit.']],
            'sheet_shifts'    => ['label' => 'Shift Close',          'hint' => 'Each shift freezes the money it recorded. View = what is waiting and your own closes; Create = close your shift; Delete = undo the latest close', 'actions' => ['view', 'create', 'delete'], 'routes' => ['admin.sheet-shifts.']],
            'sheet_statuses'  => ['label' => 'Sheet Statuses',       'hint' => 'The Daily Sheet\'s room and payment statuses are now managed under Settings → Statuses (see the rows under Settings). This row only decides who can read the History of changes made to them', 'actions' => [], 'routes' => []],
            'sheet_data'      => ['label' => 'Excel Data',           'hint' => 'Load the client\'s Excel workbook and follow their Google Sheet', 'history_hint' => 'also opens the Google Sheet history: what every sync changed or sent, and who changed it', 'actions' => ['view'], 'routes' => ['admin.sheet-setup.data.']],
        ],
        'Report and Analytics' => [
            'analytics_traffic'  => ['label' => 'Traffic Overview', 'actions' => ['view'], 'routes' => ['admin.analytics.index']],
            'analytics_sessions' => ['label' => 'Visitor Sessions', 'actions' => ['view'], 'routes' => ['admin.analytics.sessions', 'admin.analytics.sessions.']],
            'analytics_leads'    => ['label' => 'Lead Report',      'actions' => ['view'], 'routes' => ['admin.analytics.leads']],
            'analytics_sheet'    => ['label' => 'Daily Sheet report', 'hint' => 'A report on Daily Sheet guests, by dates, company and status, with what was billed, paid and is still due. Not given to anyone until ticked (the super admin always can)', 'actions' => ['view'], 'routes' => ['admin.analytics.daily-sheet', 'admin.analytics.daily-sheet.csv'], 'no_history' => true],
            'inventory_reports'  => ['label' => 'Inventory reports', 'hint' => 'Purchase history, price changes, use, wastage and stock value', 'actions' => ['view'], 'routes' => ['admin.inventory.reports.']],
            'bulk_upload'        => ['label' => 'Bulk upload', 'hint' => 'Upload many records at once from a spreadsheet (inventory items). Importing also needs the rights to add what is in the file (items, suppliers, goods received…)', 'actions' => ['view', 'create'], 'routes' => ['admin.bulk-upload.']],
        ],
        'CRM' => [
            'leads'      => ['label' => 'Leads & Enquiries', 'actions' => self::CRUD, 'routes' => ['admin.leads.']],
            'guests'     => ['label' => 'Guests',            'actions' => ['view', 'edit', 'delete'], 'routes' => ['admin.guests.']],
            'documents'  => ['label' => 'Documents',         'hint' => 'Contracts and agreements sent for signature', 'actions' => self::CRUD, 'routes' => ['admin.documents.']],
        ],
        'Content' => [
            'blog'            => ['label' => 'Blog',            'actions' => self::CRUD, 'routes' => ['admin.blog.']],
            'blog_categories' => ['label' => 'Blog Categories', 'actions' => self::CRUD, 'routes' => ['admin.blog-categories.']],
            'pages'           => ['label' => 'Pages',           'actions' => self::CRUD, 'routes' => ['admin.pages.', 'admin.builder.editPage', 'admin.builder.savePage']],
            'gallery'         => ['label' => 'Gallery',         'actions' => self::CRUD, 'routes' => ['admin.gallery.', 'admin.images.destroy']],
            'testimonials'    => ['label' => 'Testimonials',    'actions' => self::CRUD, 'routes' => ['admin.testimonials.']],
            'faqs'            => ['label' => 'FAQ',             'actions' => self::CRUD, 'routes' => ['admin.faqs.']],
            'events'          => ['label' => 'Events & Conferences', 'actions' => self::CRUD, 'routes' => ['admin.events.']],
            'restaurant'      => ['label' => 'Restaurant',      'actions' => self::CRUD, 'routes' => ['admin.restaurant.']],
            'conference'      => ['label' => 'Conference Hall & Inquiries', 'actions' => ['view', 'edit', 'delete'], 'routes' => ['admin.conference.', 'admin.conference-inquiries.']],
            'menus'           => ['label' => 'Menus',           'actions' => self::CRUD, 'routes' => ['admin.menus.']],
        ],
        'Inventory' => [
            'inventory_stock'     => ['label' => 'Stock on hand & entries', 'hint' => 'Balances and item cards', 'actions' => ['view'], 'routes' => ['admin.inventory.stock.']],
            'inventory_entries'   => ['label' => 'Stock entries',            'hint' => 'View = the list of stock entries. The ticks below choose what "New entry" offers.', 'actions' => ['view'], 'routes' => ['admin.inventory.entries.'], 'no_history' => true],
            'inventory_items'     => ['label' => 'Items',                    'actions' => self::CRUD, 'routes' => ['admin.inventory.items.']],
            'inventory_purchases' => ['label' => 'Purchase orders & suppliers', 'hint' => 'Purchase orders, goods received, returns, suppliers, reorder list', 'actions' => self::CRUD, 'routes' => ['admin.inventory.purchase-orders.', 'admin.inventory.suppliers.', 'admin.inventory.purchases.', 'admin.inventory.reorder.']],
            'inventory_issues'    => ['label' => 'Issues & transfers',       'actions' => self::CRUD, 'routes' => ['admin.inventory.issues.']],
            'inventory_wastage'   => ['label' => 'Wastage & complimentary',  'actions' => self::CRUD, 'routes' => ['admin.inventory.wastage.']],
            'inventory_counts'    => ['label' => 'Counts & bar sheets',      'actions' => self::CRUD, 'routes' => ['admin.inventory.counts.', 'admin.inventory.bar-sheet.']],
            'inventory_setup'     => ['label' => 'Inventory setup',          'hint' => 'Locations, categories, outlet sales, rules, currencies and exchange rates, opening stock', 'actions' => ['view', 'edit'], 'routes' => ['admin.inventory.setup.', 'admin.inventory.opening.']],
        ],
        'Engineering' => [
            // work.index first: it is the section's page (start page, History's way back)
            'engineering' => ['label' => 'Engineering', 'hint' => 'Machines in rooms and other places: problems, repairs, parts and warranties. View = the work list and machines; Create = add a machine; Edit = finish jobs, move machines, fill in details, regular checks; Delete = retire a machine or cancel a report', 'actions' => self::CRUD, 'routes' => ['admin.engineering.work.index', 'admin.engineering.']],
        ],
        'System' => [
            'page_builder'    => ['label' => 'Page Builder (Home & Contact)', 'actions' => ['view', 'edit'], 'routes' => ['admin.builder.editHome', 'admin.builder.saveHome', 'admin.builder.editContact', 'admin.builder.saveContact']],
            'email_templates' => ['label' => 'Email Templates', 'actions' => ['view', 'edit'], 'routes' => ['admin.email-templates.']],
            'email_design'    => ['label' => 'Email Design',    'hint' => 'Logo and footer of every email, with a preview of each email', 'actions' => ['view', 'edit'], 'routes' => ['admin.email-design.']],
            'settings'        => ['label' => 'Settings',        'hint' => 'Opens the Settings page. What is on it comes from the rows below: one View tick per section, then Statuses with its cards. Edit saves the sections they can open', 'actions' => ['view', 'edit'], 'routes' => ['admin.settings.']],
            // Settings tree. 'parent' = the row above it: a person needs that row's View (and, for a 'ceiling' child, its Edit to change anything);
            // 'history_as' = the module its changes are filed under in History, so that stays where it was.
            'settings_sections' => ['label' => 'Settings sections', 'hint' => 'Tick the sections of Settings this person can open (General, Appearance … Security). With none ticked, Settings opens on a page that says nothing is switched on for them. Statuses is the row below', 'actions' => [], 'routes' => [], 'no_history' => true, 'parent' => 'settings', 'level' => 1],
            'settings_statuses' => ['label' => 'Statuses', 'hint' => 'The Statuses section of Settings. View opens it; Edit is needed for any change in the cards below (each card also needs its own tick). A card is only shown to someone who has its View', 'actions' => ['view', 'edit'], 'routes' => ['admin.sheet-setup.statuses.'], 'no_history' => true, 'parent' => 'settings', 'level' => 1, 'history_as' => 'sheet_statuses'],
            'settings_lead_statuses' => ['label' => 'Lead status', 'hint' => 'The Lead status card: View shows it; Create adds a status; Edit renames, recolours and reorders, and sets which step of a lead\'s life moves it into a status; Delete removes a status and moves its leads', 'actions' => self::CRUD, 'routes' => ['admin.settings.lead-statuses.'], 'no_history' => true, 'parent' => 'settings_statuses', 'ceiling' => true, 'level' => 2, 'history_as' => 'settings'],
            'settings_room_statuses' => ['label' => 'Daily Sheet · Rooms status', 'hint' => 'The Rooms status card: View shows it; Create is the "Add a room status" card; Edit renames, recolours and sets the default; Delete removes a custom room status', 'actions' => self::CRUD, 'routes' => [], 'no_history' => true, 'parent' => 'settings_statuses', 'ceiling' => true, 'level' => 2],
            'settings_payment_statuses' => ['label' => 'Daily Sheet · Payment status', 'hint' => 'The Payment status card: View shows it; Create is the "Add a payment status" card; Edit renames, recolours and sets what each status does; Delete removes a custom payment status', 'actions' => self::CRUD, 'routes' => [], 'no_history' => true, 'parent' => 'settings_statuses', 'ceiling' => true, 'level' => 2],
            'companies'       => ['label' => 'Companies',       'hint' => 'Client companies bookings are billed to, and how they are invoiced', 'actions' => self::CRUD, 'routes' => ['admin.companies.']],
        ],
    ];

    /** Routes any logged-in staff member may use (dashboard, own profile, shared image picker, helpers). */
    public const ALWAYS_ALLOWED = [
        'admin.profile.', 'admin.images.index', 'admin.images.save',
        'admin.seo.remove-image', 'admin.faqs.by-category',
        'admin.inventory.item-search', // ItemSearchController checks the user can open a form with a line editor
        'admin.history.', // the controller limits it to the modules the user has History permission for
        'admin.companies.search', // CompanyController::search checks the user can pick a company somewhere
        'admin.section', // the grid lists only the pages the user may open
        'admin.docs.', // Help & docs: App\Support\Docs shows each person only the articles, parts and pictures they may see
    ];

    /** Routes only a super admin may use. */
    public const SUPER_ADMIN_ONLY = ['admin.staff.', 'admin.documents.requests.code', 'admin.documents.signing-record', 'admin.documents.restore', 'admin.amount-alerts.', 'admin.disparities.', 'admin.inventory.entries.reverse', 'admin.leads.spam', 'admin.device-approvals.', 'admin.invoices.number', 'admin.sheet.duplicates.', 'admin.sheet.door-cards.mockup', 'admin.sheet.door-cards.mockup.'];

    /** Exact route-name → action overrides (where the last segment is misleading). */
    private const ACTION_OVERRIDES = [
        'admin.restaurant.edit'        => 'view',   // singleton page screen
        'admin.restaurant.update'      => 'edit',
        'admin.conference.edit'        => 'view',
        'admin.conference.update'      => 'edit',
        'admin.builder.editHome'       => 'view',
        'admin.builder.editContact'    => 'view',
        'admin.builder.editPage'       => 'view',
        'admin.leads.proformas.show'   => 'proforma_print',  // needs "Open / print proformas"
        'admin.leads.proformas.store'  => 'proforma_create', // needs "Generate proformas"
        'admin.leads.proformas.destroy'=> 'proforma_delete', // needs "Delete proformas"
        'admin.leads.invoices.store'   => 'invoice_create',  // needs "Generate invoices"
        'admin.leads.invoices.show'    => 'invoice_print',   // needs "Open / download invoices"
        'admin.leads.invoices.pdf'     => 'invoice_print',
        'admin.leads.invoices.destroy' => 'invoice_delete',  // needs "Delete invoices"
        'admin.leads.payments.store'   => 'payment_record',
        'admin.leads.payments.proof'   => 'payment_proof',
        'admin.leads.payments.destroy' => 'payment_delete',
        'admin.leads.payments.edit' => 'payment_edit',
        'admin.leads.payments.update' => 'payment_edit',
        'admin.leads.requirements.amend' => 'edit',          // start a new requirement version
        'admin.leads.emails.store'     => 'edit',   // emailing a lead = working the lead
        'admin.leads.emails.preview'   => 'edit',
        'admin.bookings.email-preview' => 'edit',   // composing a booking email
        'admin.bookings.email-composer'=> 'edit',
        'admin.bookings.open'          => 'view',   // sidebar link: list or calendar, whichever they used last
        'admin.bookings.export'        => 'export', // needs "Export CSV"
        'admin.bookings.emails.show'   => 'view',
        'admin.bookings.dates'           => 'dates',          // needs "Change stay dates"
        'admin.bookings.tax-exempt'      => 'tax_exempt',     // needs "Mark stays tax exempt"
        'admin.bookings.people.dates'    => 'dates',          // each person's own dates (same permission)
        'admin.bookings.people.room'     => 'room',           // needs "Change a person's room"
        'admin.bookings.people.price'    => 'price',
        'admin.bookings.tab-emails'      => 'view',           // Emails / History tabs of the booking page (loaded on demand)
        'admin.bookings.tab-history'     => 'view',
        'admin.bookings.people.stay'     => 'view',           // inline editor: the controller checks room / dates / rate permissions itself
        'admin.bookings.people.store'    => 'edit',           // add / edit / remove people, make one primary
        'admin.bookings.people.destroy'  => 'edit',
        'admin.bookings.price'           => 'price',          // needs "Change room price"
        'admin.bookings.invoice.store'   => 'invoice_create', // needs "Generate invoices"
        'admin.bookings.invoice.show'    => 'invoice_print',  // needs "Open / print invoices"
        'admin.bookings.invoice.destroy' => 'invoice_delete', // needs "Delete invoices"
        'admin.bookings.queue'           => 'invoice_create', // add to / remove from the collation queue
        'admin.bookings.unqueue'         => 'invoice_create',
        'admin.bookings.payments.store'  => 'payment_record',
        'admin.bookings.payments.proof'  => 'payment_proof',
        'admin.bookings.payments.destroy'=> 'payment_delete',
        'admin.bookings.payments.edit' => 'payment_edit',
        'admin.bookings.payments.update' => 'payment_edit',
        'admin.bookings.payment'         => 'payment_refund', // mark / clear refunded
        'admin.bookings.company'         => 'edit',
        // Invoices
        'admin.invoices.show'              => 'print',
        'admin.invoices.pdf'               => 'print',
        // Client Sheet
        'admin.sheet-setup.data.preview'    => 'import',
        'admin.sheet-setup.data.import'     => 'import',
        'admin.sheet-setup.data.cancel'     => 'import',
        'admin.sheet-setup.data.remove'     => 'remove_seeded',
        'admin.sheet-setup.data.sync.run'      => 'sync',      // Google Sheet: Sync now
        'admin.sheet.availability'             => 'create',    // rooms free for the dates in the New check-in dialog
        'admin.sheet.guests.lookup'            => 'view',      // is this email / phone already a guest?
        'admin.sheet.stays.people.store'       => 'edit',      // names of the others in the room are guest details
        'admin.sheet.stays.people.update'      => 'edit',
        'admin.sheet.stays.people.destroy'     => 'edit',
        'admin.sheet.stays.move'               => 'move',      // move a guest to another room (reason required)
        'admin.sheet.stays.checkout-details'   => 'edit_checkout', // Room history: correct dates / days / total of a guest who has left
        'admin.sheet.stays.send-to-sheet'      => 'send_row',  // Daily Sheet: Send one guest's row to the Google Sheet (replaces the room's row)
        'admin.sheet.sync-warnings.rooms'      => 'move',      // "Moved" on a removed-row warning
        'admin.sheet.sync-warnings.moved'      => 'move',
        'admin.sheet.sync'                     => 'sync',      // Daily Sheet: the Sync icon (module sheet, extra "sync")
        'admin.sheet-setup.data.sync.settings' => 'connect',   // Google Sheet: choose the sheet, switch automatic sync on / off
        'admin.sheet-setup.data.sync.test'     => 'connect',   // Google Sheet: Test connection (writes nothing)
        'admin.sheet-setup.data.sync.csv'      => 'history',
        'admin.sheet-setup.data.push.settings' => 'connect',   // Send to the Google Sheet: off / preview / on and the columns
        'admin.sheet-setup.data.push.test'     => 'connect',   // …Test sending (writes nothing)
        'admin.sheet-setup.data.push.run'      => 'sync',      // …Send now
        'admin.sheet.sync-warnings.resolve'    => 'status',    // "row removed without check-out" warnings
        'admin.sheet-setup.floors.generate' => 'create',
        'admin.sheet-setup.rooms.generate'  => 'create',
        'admin.sheet.stays.check-in'        => 'status',
        'admin.sheet.stays.check-out'       => 'status',
        'admin.sheet.stays.reopen'          => 'status',
        'admin.sheet.stays.status'          => 'status',
        'admin.sheet.charges.store'         => 'charges',
        'admin.sheet.charges.destroy'       => 'charges',
        'admin.sheet.factures.store'        => 'factures',
        'admin.sheet.factures.destroy'      => 'factures',
        'admin.sheet.payments.store'        => 'payments',
        'admin.sheet.payments.destroy'      => 'payment_delete',
        'admin.sheet.payments.edit' => 'payment_edit',
        'admin.sheet.payments.update' => 'payment_edit',
        'admin.sheet.payments.proof'        => 'payments',
        'admin.sheet.refunds.store'         => 'refund',     // Refund payments (opt-in)
        'admin.sheet.refunds.config'        => 'refund',
        'admin.sheet.payments.stays'        => 'payment_split',   // Split payments between rooms (opt-in): the rooms a payment can be shared with
        'admin.sheet.payments.split-config' => 'payment_split',
        'admin.sheet.payments.split'        => 'payment_split',
        'admin.sheet.stays.payment-status'  => 'payments',   // putting a label status on the Payment status column
        'admin.sheet.rooms.history'         => 'history', // who has stayed in a room: needs the module's History permission
        'admin.sheet.rooms.history.csv'     => 'history_export',
        'admin.sheet-setup.data.sync.index' => 'history', // Google Sheet change log (both directions)
        'admin.sheet.views.store'           => 'view',   // a user's own saved views and screen preferences
        'admin.sheet.views.destroy'         => 'view',
        'admin.sheet.preferences.update'    => 'view',
        'admin.sheet.pulse'                 => 'view',   // the open Daily Sheet asks "did the Google Sheet sync change anything?"
        'admin.sheet.quickpay.list'         => 'payments',  // Quick Pay: which rooms owe something (the payment itself is admin.sheet.payments.store)
        'admin.sheet.handover.reprint'      => 'handover',
        'admin.sheet.handover.list'         => 'handover', // Hand over: the list, Print (records it), a past hand-over's page and the list of past ones
        'admin.sheet.handover.store'        => 'handover',
        'admin.sheet.handover.show'         => 'handover',
        'admin.sheet.handover.history'      => 'handover',
        'admin.sheet.door-cards.index'          => 'door_cards',          // the Door cards page
        'admin.sheet.door-cards.cards'          => 'door_cards',          // its Live cards rows, fetched a page at a time
        'admin.sheet.door-cards.grid'           => 'door_cards',          // its Live cards room grid (the default view), fetched a slice at a time
        'admin.sheet.door-cards.room'           => 'door_cards',          // one room's drawer in that grid
        'admin.sheet.door-cards.stay-cards'     => 'door_cards',          // the card chips on the Daily Sheet
        'admin.sheet.door-cards.status'         => 'door_cards',          // the Live / Offline pill on the Daily Sheet (what it shows is gated again by connectionFor)
        'admin.sheet.door-cards.download'       => 'door_cards_settings', // the reader program (zip)
        'admin.sheet.stays.key-cards'           => 'door_cards',          // "Card issued" in a guest's panel
        'admin.sheet.door-cards.master'         => 'door_cards_master',   // the Master cards tab's rows, fetched a page at a time
        'admin.sheet.door-cards.card-types'     => 'door_cards_settings', // how each card type is treated: automatic, master card or room card
        'admin.sheet.door-cards.settings'       => 'door_cards_settings', // grace, silent time, shared logins
        'admin.sheet.door-cards.readers.store'  => 'door_cards_settings', // make the reader's token
        'admin.sheet.door-cards.readers.token-done' => 'door_cards_settings', // "I have copied it": stop keeping the new token
        'admin.sheet.door-cards.readers.revoke' => 'door_cards_settings',
        'admin.sheet.door-cards.doors.update'   => 'door_cards_settings', // match a BTLock door to a room
        'admin.sheet.door-cards.readers.start'  => 'door_cards_settings', // Start integration: the server takes what the reader sends
        'admin.sheet.door-cards.doors.confirm'  => 'door_cards_settings', // check a suggested door match
        'admin.sheet.door-cards.doors.confirm-all' => 'door_cards_settings',
        'admin.sheet.door-cards.live'           => 'door_cards_settings', // Go live / take offline
        'admin.sheet-audit.insights'             => 'insights',
        'admin.sheet-audit.review'               => 'review',
        'admin.sheet-audit.schedule'             => 'schedule',
        'admin.sheet-audit.export'               => 'export',
        'admin.sheet-audit.compare'              => 'view',      // "compare with live data" only reads
        'admin.sheet-shifts.setup'               => 'setup',
        'admin.sheet.companies.payments.store'   => 'payments',
        'admin.sheet.companies.payments.destroy' => 'payment_delete',
        'admin.sheet.companies.payments.edit' => 'payment_edit',
        'admin.sheet.companies.payments.update' => 'payment_edit',
        'admin.sheet.companies.payments.proof'   => 'payments',
        'admin.sheet.companies.export'           => 'export',
        'admin.sheet.companies.csv'              => 'export',
        'admin.sheet.companies.print'            => 'print',   // Print (records it and opens the saved page), the saved page, its "printed again" note and the Printed statements list: one permission
        'admin.sheet.companies.prints.index'     => 'print',
        'admin.sheet.companies.prints.show'      => 'print',
        'admin.sheet.companies.prints.reprint'   => 'print',
        'admin.invoices.export'            => 'export',
        'admin.transactions.csv'           => 'export',
        'admin.analytics.daily-sheet.csv'  => 'export',
        'admin.invoices.stay-store'        => 'stay_create',
        'admin.invoices.collate'           => 'collate',
        'admin.invoices.collate-preview'   => 'collate',
        'admin.invoices.email-composer'    => 'email',
        'admin.invoices.email-preview'     => 'email',
        'admin.invoices.email-send'        => 'email',
        'admin.invoices.normalisee'        => 'normalisee', // amending an existing number is checked in the controller
        'admin.invoices.booking-normalisee'=> 'normalisee',
        'admin.invoices.lead-normalisee'   => 'normalisee', // also needs leads.invoice_create (checked in the controller)
        'admin.companies.financial-status' => 'financial_status', // needs "Set client financial status"
        // (Settings → Statuses → Lead status needs no overrides: its routes belong to the settings_lead_statuses module, where store = Create,
        //  update / reorder / triggers = Edit and destroy = Delete. The Daily Sheet status routes belong to settings_statuses; StatusController
        //  then checks the Rooms / Payment card of the status it is asked to touch.)
        // Settings → Leads & Analytics → Rate types (the discounts a proposal is offered at): needs the "Manage rate types" extra of the Settings module
        'admin.settings.rate-types.store'       => 'rate_types',
        'admin.settings.rate-types.update'      => 'rate_types',
        'admin.settings.rate-types.destroy'     => 'rate_types',
        // Leads → Proposal tab: recording needs "Record service proposals", opening a file needs "Open proposal files"
        'admin.leads.proposals.store'           => 'proposal_record',
        'admin.leads.proposals.update'          => 'proposal_record',
        'admin.leads.proposals.status'          => 'proposal_record',
        'admin.leads.proposals.destroy'         => 'proposal_record',
        'admin.leads.proposals.file'            => 'proposal_file',
        'admin.leads.assign'           => 'assign', // change the owner (needs "Assign to staff")
        'admin.leads.tab-activity'     => 'view',   // Activity / Stays / Website journey tabs of the lead page (loaded on demand)
        'admin.leads.tab-stays'        => 'view',
        'admin.leads.tab-journey'      => 'view',
        'admin.leads.claim'            => 'view',   // take an unassigned lead: anyone who can see leads
        'admin.leads.spam.purge'       => 'delete', // delete all spam at once
        'admin.email-design.preview'   => 'view',
        // Documents
        'admin.documents.composer'         => 'send',
        'admin.documents.preview'          => 'send',
        'admin.documents.send'             => 'send',
        'admin.documents.requests.cancel'  => 'send',
        'admin.documents.record'           => 'record',
        'admin.documents.signed'           => 'download',
        'admin.documents.versions.show'    => 'view',
        'admin.documents.lead-search'      => 'view',   // list filter + forms; only leads the user may see
        'admin.documents.search'           => 'attach', // "Add existing" on the lead page
        'admin.documents.attach'           => 'attach',
        'admin.documents.detach'           => 'detach',
        'admin.documents.emails.show'      => 'view',
        'admin.documents.versions.store'   => 'edit',
        'admin.documents.fields'           => 'edit',
        'admin.documents.status'           => 'edit',   // preview frames on the Email Design page
        'admin.gallery.import'         => 'create',
        'admin.gallery.cloudinaryLibrary' => 'view',
        // Inventory
        'admin.inventory.purchase-orders.approve'       => 'po_approve',
        'admin.inventory.purchase-orders.reject'        => 'po_approve',
        'admin.inventory.purchase-orders.receive'       => 'receive',
        'admin.inventory.purchase-orders.receive-store' => 'receive',
        'admin.inventory.purchase-orders.print'         => 'view',
        'admin.inventory.purchase-orders.record-details' => 'view', // the controller asks for Edit or "Approve purchase orders"
        'admin.inventory.purchases.create'              => 'direct_purchase',
        'admin.inventory.purchases.store'               => 'direct_purchase',
        'admin.inventory.purchases.post'                => 'receive',
        'admin.inventory.purchases.attachments.store'   => 'receive',
        'admin.inventory.purchases.attachments.show'    => 'view',
        'admin.inventory.issues.post'                   => 'post',
        'admin.inventory.wastage.post'                  => 'post',
        'admin.inventory.wastage.approve'               => 'approve',
        'admin.inventory.counts.post'                   => 'post',
        'admin.inventory.bar-sheet.post'                => 'post',
        'admin.inventory.bar-sheet.open'                => 'view',
        'admin.inventory.opening.post'                  => 'edit',
        'admin.inventory.reports.export'                => 'export',
        'admin.inventory.stock.export'                  => 'view',
        'admin.inventory.items.search'                  => 'view',
        'admin.inventory.items.units'                   => 'edit_units',
        'admin.inventory.suppliers.merge'               => 'supplier_merge',
        'admin.inventory.items.import'                  => 'create',
        'admin.inventory.items.import-template'         => 'create',
        'admin.inventory.items.import-store'            => 'create',
        'admin.inventory.suppliers.import'              => 'create',
        'admin.inventory.suppliers.import-template'     => 'create',
        'admin.inventory.suppliers.import-store'        => 'create',
        'admin.bulk-upload.inventory'                   => 'view',
        'admin.bulk-upload.template'                    => 'view',
        'admin.bulk-upload.read'                        => 'create',
        'admin.bulk-upload.preview'                     => 'create',
        // Engineering: reporting and setup are their own ticks; finishing, moving, checks and details are Edit; cancel and retire are Delete
        'admin.engineering.report.create'   => 'report',
        'admin.engineering.report.store'    => 'report',
        'admin.engineering.report.machines' => 'report',
        'admin.engineering.setup.index'     => 'setup',
        'admin.engineering.setup.update'    => 'setup',
        'admin.engineering.jobs.finish'     => 'edit',
        'admin.engineering.jobs.cancel'     => 'delete',
        'admin.engineering.machines.move'   => 'edit',
        'admin.engineering.machines.check'  => 'edit',
        'admin.engineering.machines.install' => 'edit',
        'admin.engineering.machines.undo-fitting' => 'edit',
        'admin.engineering.machines.retire' => 'delete',
        'admin.engineering.details.index'   => 'edit',
        'admin.engineering.details.edit'    => 'edit',
        'admin.engineering.details.update'  => 'edit',
    ];

    private const SUFFIX_ACTIONS = [
        'view'   => ['index', 'show', 'calendar', 'export'],
        'create' => ['create', 'store'],
        'delete' => ['destroy', 'bulkDestroy'],
    ];

    /**
     * Settings routes that also need a section of Settings: route name or prefix => section key ('*' = any section that has a form).
     * canRoute() checks it after the module permission, so menus, buttons and the route gate agree.
     */
    public const SETTINGS_ROUTE_SECTIONS = [
        'admin.settings.update'         => '*',
        'admin.settings.mail-accounts.' => 'email',
        'admin.settings.rate-types.'    => 'leads',
    ];

    /** The section of Settings a route needs on top of its module permission, or null. */
    public static function settingsSectionFor(string $route): ?string
    {
        foreach (self::SETTINGS_ROUTE_SECTIONS as $p => $section) {
            if ($route === $p || (str_ends_with($p, '.') && str_starts_with($route, $p))) {
                return $section;
            }
        }
        return null;
    }

    /**
     * What a person must ALSO hold for "module.action" to count, as [module, action] pairs. Only modules with a 'parent' (the Settings
     * tree) have any: the parent's View, or for a 'ceiling' child changing something (Create / Edit / Delete) the parent's Edit; and the
     * row's own View for anything but View. Followed up the tree, so Lead status → Edit needs Statuses → Edit, Lead status → View and
     * Settings → View.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function requirements(string $module, string $action): array
    {
        if ($needs = self::EXTRA_NEEDS["$module.$action"] ?? null) {
            return [$needs, ...self::requirements(...$needs)];
        }
        $def = self::modules()[$module] ?? null;
        $parent = $def['parent'] ?? null;
        if (!$parent) {
            return [];
        }
        $direct = [];
        if ($action !== 'view' && in_array('view', $def['actions'], true)) {
            $direct[] = [$module, 'view'];
        }
        $direct[] = [$parent, ($def['ceiling'] ?? false) && $action !== 'view' ? 'edit' : 'view'];

        $out = [];
        foreach ($direct as [$m, $a]) {
            $out["$m.$a"] = [$m, $a];
            foreach (self::requirements($m, $a) as [$rm, $ra]) {
                $out["$rm.$ra"] = [$rm, $ra];
            }
        }
        return array_values($out);
    }

    /** The module a change is filed under in History (a few rows of the Settings tree keep the module they had before). */
    public static function historyModule(string $module): string
    {
        return self::modules()[$module]['history_as'] ?? $module;
    }

    private static ?array $modulesCache = null;

    /** Flat list: module key => definition (+ group). */
    public static function modules(): array
    {
        if (self::$modulesCache !== null) {
            return self::$modulesCache;
        }
        $out = [];
        foreach (self::MODULES as $group => $mods) {
            foreach ($mods as $key => $def) {
                if (empty($def['no_history'])) {
                    $def['actions'][] = self::HISTORY;
                }
                $def['extras'] = self::EXTRAS[$key] ?? [];
                array_push($def['actions'], ...array_keys($def['extras']));
                $out[$key] = $def + ['group' => $group];
            }
        }
        return self::$modulesCache = $out;
    }

    /**
     * Pages a staff member can be sent to after signing in: route name => "Group › Label".
     * Only pages without route parameters (the section's main page).
     */
    public static function landingPages(): array
    {
        $out = [];
        foreach (self::modules() as $key => $def) {
            $route = \App\Http\Controllers\Admin\HistoryController::sectionRoute($key);
            if ($route && !isset($out[$route])) {
                $out[$route] = ($def['group'] === 'General' ? '' : $def['group'] . ' › ') . $def['label'];
            }
        }
        return $out;
    }

    /** Display name of an action, including module extras ("Assign to staff"). */
    public static function actionLabel(string $module, string $action): string
    {
        return self::EXTRAS[$module][$action]['label'] ?? self::ACTIONS[$action] ?? ucfirst($action);
    }

    /** Every valid "module.action" string. */
    public static function all(): array
    {
        $all = [];
        foreach (self::modules() as $key => $def) {
            foreach ($def['actions'] as $a) {
                $all[] = "$key.$a";
            }
        }
        return $all;
    }

    private static function matches(string $route, array $patterns): bool
    {
        foreach ($patterns as $p) {
            if ($route === $p || (str_ends_with($p, '.') && str_starts_with($route, $p))) {
                return true;
            }
        }
        return false;
    }

    public static function isAlwaysAllowed(string $route): bool
    {
        return self::matches($route, self::ALWAYS_ALLOWED);
    }

    public static function isSuperAdminOnly(string $route): bool
    {
        return self::matches($route, self::SUPER_ADMIN_ONLY);
    }

    /**
     * Resolve a route name to [module, action], or null when unmapped.
     * The longest matching prefix wins (so admin.blog-categories.* never resolves to blog).
     */
    public static function forRoute(string $route): ?array
    {
        $best = null;
        $bestLen = -1;
        foreach (self::modules() as $key => $def) {
            foreach ($def['routes'] as $p) {
                if (($route === $p || (str_ends_with($p, '.') && str_starts_with($route, $p))) && strlen($p) > $bestLen) {
                    $best = $key;
                    $bestLen = strlen($p);
                }
            }
        }
        if (!$best) {
            return null;
        }

        $action = self::ACTION_OVERRIDES[$route] ?? null;
        if (!$action) {
            $last = substr($route, strrpos($route, '.') + 1);
            $action = 'edit'; // toggles, status changes, reorder, notes, saves…
            foreach (self::SUFFIX_ACTIONS as $a => $suffixes) {
                if (in_array($last, $suffixes, true)) {
                    $action = $a;
                    break;
                }
            }
        }

        // Modules without a given action fall back to the closest one they have (e.g. guests have no create)
        $available = self::modules()[$best]['actions'];
        if (!in_array($action, $available, true)) {
            $action = in_array('edit', $available, true) && $action !== 'view' ? 'edit' : 'view';
        }

        return [$best, $action];
    }
}
