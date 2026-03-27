# Copilot Instructions for USA Manufacturing Management System

## Architecture Overview
This is a **PHP 8.2 + MariaDB manufacturing management system** managing work orders, materials inventory, production tracking, and batch processing. No frameworks—vanilla PHP with MySQLi prepared statements.

### Core Modules
- **`mtrl_system/`**: Material/inventory management (queries, issues, receiving, vendor management)
- **`wo/`**: Work order lifecycle (creation, packing, shipping, tracking, barcode printing)
- **`report/`**: Real-time dashboards (monitoring, alarms, machine logs, summaries)
- **`batchapp/`**: ETL and scheduled tasks (file movements, CSV imports, data synchronization)
- **`api/api.php`** & **`api.php`**: RESTful GET endpoints for external integrations

## Technology Stack & Conventions

### Database
- **Connection**: `batchapp/db.php` (centralized MySQLi instance)
- **Charset**: Always `utf8mb4` (supports Chinese, Emoji, Unicode)
- **Credentials**: Host `192.168.1.150`, DB `ido`, User `pv_power`
- **Query Pattern**: Prepared statements **always**—use `$conn->prepare()` + `bind_param("iis...") + execute()`
- **Type strings**: `'i'` (int), `'s'` (string), `'d'` (float)
- **Tables**: Naming prefix—`c_` (config), `h_` (historical), `h_mat_` (material), `h_dax_` (external data)

### Include Paths
All PHP files include `db.php` relative to their location:
- From `wo/*.php`: `include '../batchapp/db.php';`
- From `mtrl_system/*.php`: `include '../../batchapp/db.php';`
- From `report/*.php`: `include '../batchapp/db.php';`

### Frontend & UI Patterns
- **CSS**: Tailwind CSS (`css/tailwind.min.css`), no build step—direct import
- **Rich Text**: Quill editor (`js/quill.js`, `css/quill.snow.css`) for notes/descriptions with image support
- **Utilities**: 
  - `chart.js` for real-time dashboards
  - `xlsx.full.min.js` for Excel export/import
  - `JsBarcode.all.min.js` for ZPL barcode generation
- **Modal/Animation**: Tailwind classes + inline `<style>` for transitions (e.g., `opacity 0.25s ease`)

### Language Support
- **Bilingual**: Chinese (Traditional, `zh-TW`) & English (`en_US`)
- **URL param**: `?lang=zh` or `?lang=en` routes language selection
- **Session**: `$_SESSION['logged_in']` for admin auth; login form in `index.php` with password hashing

## Key Workflows & Patterns

### API Design (api.php & api/api.php)
```php
// RESTful GET with action-based routing
$action = $_GET['action'] ?? '';
$api_key = $_GET['api_key'] ?? '';

// Must validate API_SECRET_KEY (⚠️ currently 'MySecretKey123456'—change for production)
if ($api_key !== API_SECRET_KEY) {
    http_response_code(401);
    send_json_response(['status' => 'error', 'message' => 'Invalid API Key']);
}

// Route by action: get_work_order, get_daily_production, etc.
switch ($action) {
    case 'get_work_order':
        // standard fetch + return JSON
        break;
}
```

### Form Processing Pattern (workorder_form.php, material add/edit)
```php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate & extract POST data
    // INSERT or UPDATE with prepared statement
    // Redirect with ?msg=saved on success
}
// Pre-fill form from GET['id'] if editing
```

### Batch Job Pattern (file_move_*.php, import_el_csv_*.php)
```php
// Use try-catch for external operations (file I/O, remote API calls)
// Log results to database (file_move_log, import_history tables)
// For QNAP cross-mount: use copy() + unlink() instead of rename()
// Echo progress updates suitable for cron/scheduled task output
```

### Data Query Pattern (mtrl_query/query.php, report/*.php)
```php
// POST-based filtering: accept material_type, vendor, date ranges
// Bind dynamic parameters: $params = ['s', $value1]; $sql .= "AND field = ? ";
// Fetch results and display with Tailwind table styling
```

### Barcode & Print Integration (wo/steel_id_api.php, send_zpl_to_printer.php)
- Generate/validate barcode with `steel_id` before printing
- Use JSON POST API responses: `{ 'success': bool, 'steel_ids': [...] or 'message': '...' }`
- Send ZPL commands to physical printer via `send_zpl_to_printer.php`
- Strict validation: require all mandatory material bindings before barcode generation

## Common File Structures

### New Feature Checklist
1. **Database**: ALTER TABLE (new column) or CREATE TABLE for new entity
2. **Form**: Create `*_form.php` (GET for edit/create, POST for save)
3. **List/Query**: Create `*_list.php` or `*_query.php` with Tailwind table
4. **API Endpoint** (if external): Add `case 'action_name':` in `api.php`
5. **Session/Auth**: Check `$_SESSION['logged_in']` for admin-only pages; redirect to `index.php?logout` if needed

### Error Handling
- Display errors in HTML: `<p class="text-red-600">Error: <?php echo htmlspecialchars($msg); ?></p>`
- Log errors via `error_log()` for background jobs (cron)
- API errors: Return `{ 'status': 'error', 'message': '...' }` with appropriate HTTP status code

### Security
- **Always use prepared statements** to prevent SQL injection
- **Validate input**: Use `filter_var()` for int/float, sanitize strings with `htmlspecialchars()`
- **API keys**: Define in config, not hardcoded (see `api.php` warning)
- **Session**: Regenerate ID on login, destroy on logout

## File Organization Examples

**Related files for work order feature:**
- [wo/workorder_list.php](wo/workorder_list.php) – list/search
- [wo/workorder_form.php](wo/workorder_form.php) – create/edit form
- [wo/batch_packing.php](wo/batch_packing.php) – packing workflow
- [wo/steel_id_api.php](wo/steel_id_api.php) – barcode generation

**Material Management Stack:**
- [mtrl_system/mtrl_query/index.php](mtrl_system/mtrl_query/index.php) – filter interface
- [mtrl_system/mtrl_query/query.php](mtrl_system/mtrl_query/query.php) – query execution
- [mtrl_system/mtrl_issue.php](mtrl_system/mtrl_issue.php) – material checkout

**Batch Processing:**
- [batchapp/db.php](batchapp/db.php) – centralized DB connection
- [batchapp/file_move*.php](batchapp/) – QNAP file archival (copy→unlink pattern)
- [batchapp/import_el_csv_*.php](batchapp/) – CSV ingestion with logging
- [batchapp/sync_materials.php](batchapp/sync_materials.php) – data synchronization

## Development Tips
- **Testing APIs**: Use `?api_key=MySecretKey123456&action=get_work_order&order_no=WO001` in browser
- **Debug queries**: Add `error_log(json_encode($sql))` before `$conn->prepare()`
- **Date format**: Consistently use `Y-m-d` for database, display as localized via PHP/JS
- **Timezone**: Be aware of server vs. client timezone for batch job scheduling
- **File paths**: Use `/` for QNAP paths (not `\`); avoid hardcoding—use `dirname(__FILE__)` or `__DIR__`
