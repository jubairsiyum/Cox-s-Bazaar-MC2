# SR/DSR user management simplification

This change removes product brand assignment from SR/DSR user management. The 'Create SR/DSR User' shortcut was removed from the Administration menu and DSR dashboard, and the 'Assigned product brands' section was fully removed from the user creation/edit form. Brand assignment validation and sync logic were stripped from the controller and request validators.

The implementation is correct. All five change areas identified in the requirements were addressed: menu entry removed, dashboard button removed, form section removed, controller logic removed, validation rules removed. The Brand model import was properly cleaned up. No syntax errors were introduced. SR/DSR users can still be created and edited through the standard Users page; only the brand assignment capability was removed.

**Watch for:** None. The change is complete and clean.

**Verdict**: APPROVED

---

## High-level view

The menu item and button that linked directly to `/users/create` were removed from MenuHelper and the DSR dashboard. The user form no longer presents brand checkboxes or loads brand data. The UserController no longer queries brands, no longer syncs brand assignments when storing or updating users, and no longer imports the Brand model. Request validators no longer validate `brand_ids` input. The DsrProfile model's `brandAssignments()` relationship remains in place but is now unused in the user management flow.

<details>
<summary>Issues (0)</summary>

No blocking issues found. The implementation is complete and clean.

</details>

<details>
<summary>Details</summary>

## Menu and navigation cleanup

The 'Create SR / DSR User' menu item was removed from the Administration section in MenuHelper. The DSR dashboard no longer shows a 'Create SR / DSR User' button.

## Form simplification

The user form previously displayed an 'Assigned product brands' section with brand checkboxes and explanatory text about brand restrictions. The section loaded brand data from the controller and pre-selected brands based on the user's active brand assignments. The entire section was removed: no brand checkboxes, no explanatory text, no `$dsrBrandIds` variable initialization.

## Controller logic removal

UserController's `create()` and `edit()` methods no longer query the Brand model or pass `$brands` to the view. The `syncDsrProfile()` method no longer processes `brand_ids` from validated input, no longer deactivates old brand assignments, and no longer creates new brand assignments. A 13-line block that handled brand assignment sync was removed. The Brand model import was removed from the controller's use statements. The remaining DSR profile sync logic (settlement frequency, retailer assignments, role assignment) was untouched.

The brand assignment deactivation call that previously ran when a representative profile was deactivated is gone. When a profile is deactivated now, retailer assignments are deactivated but brand assignments are left as-is.

## Validation cleanup

StoreUserRequest and UpdateUserRequest previously validated `brand_ids` as an optional array of integers with existence checks against the brands table. Both validation rules were removed.

## Orphaned data structures

The DsrProfile model's `brandAssignments()` relationship is still defined and functional. The database table `dsr_brand_assignments` likely still exists and may contain historical assignment records. These were not removed as part of this change. If brand assignment is never coming back, the relationship and table could be dropped in a future migration, but leaving them in place is harmless and preserves data for reporting or audit purposes.

</details>

<details>
<summary>File map</summary>

- `app/Helpers/MenuHelper.php` — 'Create SR / DSR User' menu item removed from Administration subItems
- `app/Http/Controllers/Admin/UserController.php` — Brand model import removed, brands query removed from create()/edit(), brand sync logic removed from syncDsrProfile()
- `app/Http/Requests/User/StoreUserRequest.php` — brand_ids validation rules removed
- `app/Http/Requests/User/UpdateUserRequest.php` — brand_ids validation rules removed
- `resources/views/admin/users/_form.blade.php` — Assigned product brands section removed, $dsrBrandIds variable removed, brand_ids error display removed
- `resources/views/dsr/index.blade.php` — 'Create SR / DSR User' button removed

[Full diff in commit 86f29f4](https://github.com/user/repo/commit/86f29f4)

</details>
