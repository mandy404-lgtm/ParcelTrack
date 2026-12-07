# ParcelTrack – Module 3: Delivery Update and Admin Dashboard

Owner: Member 3 – GOVINESH SARMA (303520)

Module 3 covers these features: the Admin assigns parcels to Riders, each Rider sees only their own parcels, the Rider updates the delivery status, uploads a proof-of-delivery photo, and the Admin dashboard shows a summary of parcels by status (requirements SPTS_12 to SPTS_16).

---

## 1. Files in this module

| File | New / changed | What it does |
|---|---|---|
| `includes/delivery.php` | NEW | Status list, allowed status flow, dashboard counts, history recording, photo validation and storage |
| `admin/assign_parcels.php` | NEW | Assign unassigned parcels to an active Rider; reassign before Out for Delivery |
| `admin/parcels.php` | NEW | All parcels, filter by status / tracking number, pagination |
| `admin/parcel_view.php` | NEW | One parcel: details, status history (who + when), assignment history, proof photo |
| `admin/view_proof.php` | NEW | Streams the proof photo to Admins only (photo is outside the web root) |
| `admin/dashboard.php` | CHANGED | Adds "Parcels by status" (5 counts) and "Latest delivery updates" to Member 1's dashboard |
| `rider/my_deliveries.php` | NEW | Rider's own assigned parcels only |
| `rider/update_parcel.php` | NEW | Status update + photo upload + success pop-up |
| `scripts/purge_old_proofs.php` | NEW | Deletes proof photos 12 months after delivery (Policy P3), command line only |
| `sql/module3_delivery.sql` | NEW | Creates `delivery_proofs` table + indexes |
| `assets/css/module3-additions.css` | NEW | Paste at the end of `assets/css/app.css` |
| `tests/Module3_Security_Test_Cases.xlsx` | NEW | Security test cases (fill in Actual result while testing) |

---

## 2. Setup (do these in order)

### Step 1 – Copy the files
Copy every file into `C:\xampp\htdocs\parceltrack\` using the same folders. `admin/dashboard.php` **replaces** the current one. It keeps all of Member 1's account statistics.

### Step 2 – Database
phpMyAdmin → `parceltrack_db` → **SQL** tab → paste `sql/module3_delivery.sql` → **Go**.
- If you see "Duplicate key name" for an index, that index already exists. You can ignore it.
- Look at the result of `SHOW COLUMNS FROM parcels LIKE 'current_status'`. If it is an ENUM, it must include all five values: `'Registered','Assigned','Out for Delivery','Delivered','Failed'`.

### Step 3 – Private photo folder (outside the web root)
Create the folder `C:\xampp\parceltrack_private\proofs`. It sits **beside** `htdocs`, not inside it, so Apache can never serve the files directly.
Then add this line to `config/database.local.php` (this file is already git-ignored):

```php
    'proof_upload_dir' => 'C:/xampp/parceltrack_private/proofs',
```

### Step 4 – CSS
Copy everything in `assets/css/module3-additions.css` to the **end** of `assets/css/app.css`.

### Step 5 – Sidebar links (shared file `includes/functions.php`)
In `page_header()`, find the `if ($role === 'Admin') {` block and add the two Admin links below. Then add the Rider block after it:

```php
    if ($role === 'Admin') {
        // ... existing Create rider / Manage users links ...
        echo '<a class="' . ($active === 'assign' ? 'active' : '') .
            '" href="assign_parcels.php">⇄ &nbsp; Assign parcels</a>';
        echo '<a class="' . ($active === 'all_parcels' ? 'active' : '') .
            '" href="parcels.php">▤ &nbsp; All parcels</a>';
    }

    if ($role === 'Rider') {
        echo '<a class="' . ($active === 'deliveries' ? 'active' : '') .
            '" href="my_deliveries.php">⛟ &nbsp; My deliveries</a>';
    }
```

The audit events this module uses (`PARCEL_ASSIGNED`, `PARCEL_STATUS_CHANGED`, `PROOF_UPLOADED`, `UPLOAD_REJECTED`, `PARCEL_ACCESS_DENIED`) are already in the `$allowedEvents` list in `functions.php`, so no change is needed there.

### Step 6 – PHP extensions (recommended)
Open `C:\xampp\php\php.ini` and make sure these lines do **not** start with `;`:
```
extension=gd
extension=fileinfo
extension=exif
```
Then restart Apache. **gd** re-saves every photo, which removes hidden code and GPS data. The module still works without it, but the re-saving step is skipped.

### Step 7 – Test data (fictitious only, Policy P4)
1. Log in as Admin and create **two** Riders, e.g. `rider1@test.com` and `rider2@test.com`.
2. Log in as a Seller and register 3–4 parcels with made-up names and addresses.
3. Register one parcel with the recipient name `<script>alert(1)</script>` for the XSS test.

---

## 3. How each security control is met (rubric Item 2a)

| # | Control (from Module Allocation table) | Where |
|---|---|---|
| 1 | **Rider sees and updates only assigned parcels (server-side check)** | `load_assigned_parcel()` in `rider/update_parcel.php` joins `parcel_assignments` on `rider_id = logged-in rider AND ended_at IS NULL`. The check runs again inside the transaction with `FOR UPDATE`. A wrong ID shows "Parcel not found" and logs `PARCEL_ACCESS_DENIED`. |
| 2 | **Only Admin can assign** | `require_role('Admin')` at the top of every admin page (returns 403). The chosen Rider must be `role='Rider' AND account_status='Active'`. |
| 3 | **Upload checks type, size and real content, renames, stores outside web root** | `validate_proof_upload()`: PHP error codes, `is_uploaded_file`, 5 MB limit, file-name rule (blocks `shell.php.jpg`), magic bytes, `getimagesize`, `finfo`, dimension limit, PHP-code scan. `store_proof_photo()`: random 32-hex name, re-encoded with GD, saved in `parceltrack_private/proofs`. The folder refuses to work if it is inside the web root. The photo is only shown through `admin/view_proof.php` (Admin only, `nosniff`). |
| 4 | **Status changes logged with user and time** | `record_status_change()` writes `parcel_status_history (parcel_id, status, changed_by_user_id, changed_at)`. Also `audit_log('PARCEL_STATUS_CHANGED', ...)`. |
| 5 | **Parameterised queries** | Every query uses `prepare()` + `execute([...])`. IDs go through `FILTER_VALIDATE_INT` first. |
| 6 | **Output encoding in parcel lists** | Every value is printed with `e()` (htmlspecialchars). Status badges use a fixed class list. |

**Extra controls:** CSRF token on every form. Status flow whitelist (`RIDER_TRANSITIONS`). Transactions with rollback, and a photo is deleted if its database update fails. Each parcel can have only one photo (UNIQUE key). Recipient phone and address are hidden from the Rider once the delivery is finished (P3). Photos are purged after 12 months (P3).

**Policies (Item 2b):** P1 – role checks on the server, active Riders only, disabled Riders cannot receive parcels. P3 – need-to-know display, photos never public, EXIF/GPS removed, 12-month purge. P5 – assignment, status change, upload and rejected upload are all logged without addresses. P4 – the upload path lives in the git-ignored config, and only test data is used.

**Exceptions handled (Item 2c), each with a generic message and details in the PHP error log only:**
1. Invalid status value
2. Status change not allowed by the flow
3. Parcel not found / not assigned (IDOR)
4. Rejected upload (type, content or dimensions)
5. File too large (both the 5 MB limit and requests over the server's post size limit)
6. Missing photo
7. Database error (rollback)
8. File save error (cleanup)
9. Concurrent change by someone else
10. Missing photo file when an Admin views it

---

## 4. Live demo script (about 8–10 minutes)

1. **Admin → Dashboard.** Show the 5 status counts. Note that they reload on each refresh.
2. **Admin → Assign parcels.** Assign a parcel to Rider 1. The count moves from Registered to Assigned. Reassign it to Rider 2, then back to Rider 1.
3. **XSS:** the `<script>` parcel shows as plain text in the Assign list.
4. **Rider 1 → My deliveries.** Only Rider 1's parcels appear. Log in as Rider 2 and show their list is different.
5. **IDOR:** as Rider 2, open `rider/update_parcel.php?id=<Rider 1's parcel id>` → "Parcel not found". Then try `?id=1 OR 1=1` → "Parcel not found".
6. **Status flow:** as Rider 1, set the parcel to Out for Delivery. Show the history row with the time.
7. **Upload attacks:** choose Delivered and upload `shell.php`, then `shell.php.jpg`, then an image larger than 5 MB → each one is rejected with a message.
8. **Valid upload:** upload a real JPG → the success pop-up appears and the details are hidden from the Rider.
9. Open `C:\xampp\parceltrack_private\proofs` and show the random file name. Try `http://localhost/parceltrack_private/...` → it cannot be opened from the web.
10. **Admin → All parcels → View.** Show the history with who and when, and the proof photo.
11. **Role checks:** as Rider, open `admin/assign_parcels.php` → 403. As Seller, open `admin/dashboard.php` → 403.
12. **Logs:** phpMyAdmin → `audit_logs`. Show `PARCEL_ASSIGNED`, `PARCEL_STATUS_CHANGED`, `PROOF_UPLOADED`, `UPLOAD_REJECTED` and `PARCEL_ACCESS_DENIED`, with no addresses stored.

---

## 5. Git commits (ownership evidence)

Commit these yourself, from your own account, in small steps, for example:
```
git checkout -b module3-delivery
git add sql/module3_delivery.sql includes/delivery.php
git commit -m "M3: delivery_proofs table and delivery helpers"
git add admin/assign_parcels.php
git commit -m "M3: admin assigns and reassigns parcels to active riders"
git add rider/my_deliveries.php rider/update_parcel.php
git commit -m "M3: rider assigned list, status update, proof upload outside web root"
git add admin/parcels.php admin/parcel_view.php admin/view_proof.php admin/dashboard.php
git commit -m "M3: admin dashboard status summary, parcel view and proof viewer"
git add scripts/purge_old_proofs.php tests/
git commit -m "M3: 12-month proof purge and security test cases"
```
Do **not** commit `config/database.local.php` or the `parceltrack_private` folder.
