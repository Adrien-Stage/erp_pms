<?php

namespace Tests\Fixtures;

use PDO;

/**
 * Schéma SQLite fidèle aux tables cibles de wetchah_app pour tester de bout en
 * bout l'installation multi-mois, le filtrage par modules et la purge propre.
 */
final class DemoTenantSchema
{
    public static function boot(): PDO
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');

        $statements = [
            'CREATE TABLE departments (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, slug TEXT UNIQUE, name TEXT, work_regime_id INTEGER)',
            'CREATE TABLE work_regimes (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, mode TEXT, is_default INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1)',
            'CREATE TABLE work_shifts (id INTEGER PRIMARY KEY AUTOINCREMENT, work_regime_id INTEGER, name TEXT, starts_at TEXT, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1)',
            'CREATE TABLE shift_weeks (id INTEGER PRIMARY KEY AUTOINCREMENT, department_id INTEGER, week_start TEXT, published_at TEXT, published_by INTEGER, sent TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE shift_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, work_shift_id INTEGER, department_id INTEGER, date TEXT, assigned_by INTEGER, source TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, slug TEXT UNIQUE, name TEXT, description TEXT)',
            'CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, phone TEXT, password TEXT, must_change_password INTEGER DEFAULT 0, email_verified_at TEXT, role TEXT, department_id INTEGER, is_active INTEGER DEFAULT 1, remember_token TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE role_user (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER REFERENCES users(id) ON DELETE CASCADE, role_id INTEGER, level TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE customers (id INTEGER PRIMARY KEY AUTOINCREMENT, first_name TEXT, last_name TEXT, email TEXT, phone TEXT, city TEXT, country TEXT, nationality TEXT, id_document_type TEXT, id_document_number TEXT, loyalty_level TEXT, loyalty_points INTEGER DEFAULT 0, is_vip INTEGER DEFAULT 0, total_nights_stayed INTEGER DEFAULT 0, total_spent INTEGER DEFAULT 0, partner_organization_id INTEGER, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE partner_organizations (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, code TEXT, type TEXT, contact_name TEXT, contact_email TEXT, contact_phone TEXT, valid_from TEXT, valid_until TEXT, discount_type TEXT, discount_value INTEGER DEFAULT 0, room_discount_type TEXT, room_discount_value INTEGER DEFAULT 0, restaurant_discount_percent INTEGER DEFAULT 0, shop_discount_percent INTEGER DEFAULT 0, billing_terms TEXT, has_convention INTEGER DEFAULT 1, is_active INTEGER DEFAULT 1, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE wallets (id INTEGER PRIMARY KEY AUTOINCREMENT, owner_type TEXT, owner_id INTEGER, currency TEXT, balance INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE wallet_entries (id INTEGER PRIMARY KEY AUTOINCREMENT, wallet_id INTEGER, request_key TEXT, fingerprint TEXT, kind TEXT, amount INTEGER, balance_after INTEGER, metadata TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE room_types (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, name TEXT, description TEXT, base_capacity INTEGER, max_capacity INTEGER, base_price INTEGER, size_sqm INTEGER, bed_configuration TEXT, includes_breakfast INTEGER DEFAULT 0, allows_extra_bed INTEGER DEFAULT 0, extra_bed_price INTEGER DEFAULT 0, amenities TEXT, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE rooms (id INTEGER PRIMARY KEY AUTOINCREMENT, room_type_id INTEGER REFERENCES room_types(id), number TEXT UNIQUE, floor TEXT, view_type TEXT, status TEXT, minibar_due_booking_id INTEGER, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE room_images (id INTEGER PRIMARY KEY AUTOINCREMENT, room_id INTEGER REFERENCES rooms(id) ON DELETE CASCADE, path TEXT, sort_order INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE room_rates (id INTEGER PRIMARY KEY AUTOINCREMENT, room_type_id INTEGER, name TEXT, rate_type TEXT, start_date TEXT, end_date TEXT, days_of_week TEXT, price_adjustment_type TEXT, price_adjustment INTEGER, is_active INTEGER DEFAULT 1, priority INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE service_items (id INTEGER PRIMARY KEY AUTOINCREMENT, category TEXT, name TEXT, description TEXT, price INTEGER, duration_minutes INTEGER, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE room_packages (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, code TEXT, description TEXT, meals TEXT, service_item_ids TEXT, pricing_mode TEXT, price INTEGER, room_discount_type TEXT, room_discount_value INTEGER DEFAULT 0, room_type_ids TEXT, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE room_cost_sheets (id INTEGER PRIMARY KEY AUTOINCREMENT, room_type_id INTEGER UNIQUE, reference_occupants INTEGER, avg_length_of_stay REAL, fixed_cost_per_night INTEGER, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE room_cost_items (id INTEGER PRIMARY KEY AUTOINCREMENT, room_type_id INTEGER NOT NULL, category TEXT, label TEXT, basis TEXT, quantity REAL, unit_cost INTEGER, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE points_of_sale (id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, name TEXT, slug TEXT UNIQUE, kind TEXT, services TEXT, service_modes TEXT, series_prefix TEXT, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE point_of_sale_user (id INTEGER PRIMARY KEY AUTOINCREMENT, point_of_sale_id INTEGER, user_id INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE spaces (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, slug TEXT UNIQUE, capacity INTEGER, point_of_sale_id INTEGER, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE group_bookings (id INTEGER PRIMARY KEY AUTOINCREMENT, group_code TEXT UNIQUE, contact_customer_id INTEGER, booker_id INTEGER, group_name TEXT, event_type TEXT, start_date TEXT, end_date TEXT, total_deposit_required INTEGER DEFAULT 0, total_deposit_paid INTEGER DEFAULT 0, status TEXT, rooming_list_sent INTEGER DEFAULT 0, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE bookings (id INTEGER PRIMARY KEY AUTOINCREMENT, room_id INTEGER REFERENCES rooms(id), customer_id INTEGER REFERENCES customers(id), group_booking_id INTEGER, partner_organization_id INTEGER, room_package_id INTEGER, booking_number TEXT UNIQUE, status TEXT, check_in TEXT, check_in_time TEXT, check_out TEXT, actual_check_in TEXT, actual_check_out TEXT, adults_count INTEGER, children_count INTEGER, total_nights INTEGER, price_per_night INTEGER, total_room_amount INTEGER, extras_amount INTEGER DEFAULT 0, package_amount INTEGER DEFAULT 0, tax_amount INTEGER DEFAULT 0, discount_amount INTEGER DEFAULT 0, total_amount INTEGER, deposit_amount INTEGER DEFAULT 0, paid_amount INTEGER DEFAULT 0, balance_due INTEGER DEFAULT 0, source TEXT, checkin_code TEXT, checkin_attempts INTEGER DEFAULT 0, code_recipient TEXT, created_by INTEGER, checked_in_by INTEGER, checked_out_by INTEGER, cancelled_at TEXT, cancellation_reason TEXT, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE folio_items (id INTEGER PRIMARY KEY AUTOINCREMENT, booking_id INTEGER REFERENCES bookings(id), customer_id INTEGER, type TEXT, description TEXT, quantity REAL, unit_price INTEGER, total_price INTEGER, is_complimentary INTEGER DEFAULT 0, earns_points INTEGER DEFAULT 1, recorded_by INTEGER, occurred_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE guests (id INTEGER PRIMARY KEY AUTOINCREMENT, booking_id INTEGER REFERENCES bookings(id), customer_id INTEGER, first_name TEXT, last_name TEXT, nationality TEXT, id_document_type TEXT, id_document_number TEXT, phone TEXT, email TEXT, checked_in_at TEXT, checked_in_by INTEGER, is_primary_guest INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE payments (id INTEGER PRIMARY KEY AUTOINCREMENT, booking_id INTEGER REFERENCES bookings(id), customer_id INTEGER, partner_organization_id INTEGER, invoice_id INTEGER, amount INTEGER, currency TEXT, method TEXT, status TEXT, purpose TEXT, payment_origin TEXT, reference TEXT, external_reference TEXT, paid_at TEXT, processed_by INTEGER, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE invoices (id INTEGER PRIMARY KEY AUTOINCREMENT, kind TEXT, booking_id INTEGER REFERENCES bookings(id), customer_id INTEGER, invoice_number TEXT UNIQUE, invoice_date TEXT, subtotal INTEGER, tax_amount INTEGER DEFAULT 0, tourist_tax_amount INTEGER DEFAULT 0, total_amount INTEGER, paid_amount INTEGER DEFAULT 0, balance_due INTEGER DEFAULT 0, status TEXT, legal_notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE invoice_items (id INTEGER PRIMARY KEY AUTOINCREMENT, invoice_id INTEGER REFERENCES invoices(id) ON DELETE CASCADE, description TEXT, quantity REAL, unit_price INTEGER, total_price INTEGER, tax_rate REAL, tax_amount INTEGER, category TEXT, source_type TEXT, source_id INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE loyalty_transactions (id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, booking_id INTEGER, points INTEGER, type TEXT, description TEXT, balance_after INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE reception_sales (id INTEGER PRIMARY KEY AUTOINCREMENT, sale_number TEXT UNIQUE, user_id INTEGER, customer_id INTEGER, customer_name TEXT, booking_id INTEGER, payment_type TEXT, payment_method TEXT, payment_status TEXT, subtotal INTEGER, tax_amount INTEGER, total_amount INTEGER, paid_at TEXT, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE reception_sale_items (id INTEGER PRIMARY KEY AUTOINCREMENT, reception_sale_id INTEGER, service_item_id INTEGER, category TEXT, name TEXT, quantity REAL, unit_price INTEGER, total_price INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE suppliers (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, code TEXT, category TEXT, contact_name TEXT, email TEXT, phone TEXT, address TEXT, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE storage_zones (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_units (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, abbreviation TEXT UNIQUE, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_items (id INTEGER PRIMARY KEY AUTOINCREMENT, stock_category_id INTEGER, storage_zone_id INTEGER, name TEXT, reference TEXT, unit TEXT, current_stock REAL, min_stock REAL, average_cost INTEGER, last_purchase_price INTEGER, supplier_id INTEGER, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_item_supplier (id INTEGER PRIMARY KEY AUTOINCREMENT, stock_item_id INTEGER, supplier_id INTEGER, purchase_price INTEGER, priced_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_movements (id INTEGER PRIMARY KEY AUTOINCREMENT, stock_item_id INTEGER, type TEXT, quantity REAL, stock_after REAL, unit_cost INTEGER, source_type TEXT, source_id INTEGER, reason TEXT, user_id INTEGER, occurred_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE service_stores (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE, department TEXT, restaurant_service TEXT, point_of_sale_id INTEGER, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE purchase_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, number TEXT UNIQUE, department TEXT, priority TEXT, status TEXT, purpose TEXT, total_estimated_amount INTEGER, requested_by INTEGER, reviewed_by INTEGER, reviewed_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE purchase_request_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, purchase_request_id INTEGER, stock_item_id INTEGER, quantity_requested REAL, estimated_unit_price INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE purchase_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, purchase_request_id INTEGER, number TEXT UNIQUE, supplier_id INTEGER, status TEXT, expected_at TEXT, sent_at TEXT, received_at TEXT, total_amount INTEGER, notes TEXT, created_by INTEGER, received_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE purchase_order_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, purchase_order_id INTEGER, stock_item_id INTEGER, quantity_ordered REAL, quantity_received REAL, unit_price INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE goods_receipts (id INTEGER PRIMARY KEY AUTOINCREMENT, number TEXT UNIQUE, purchase_order_id INTEGER, supplier_id INTEGER, delivery_note_number TEXT, received_at TEXT, status TEXT, total_amount INTEGER, notes TEXT, received_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE goods_receipt_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, goods_receipt_id INTEGER, purchase_order_line_id INTEGER, stock_item_id INTEGER, quantity_ordered REAL, quantity_delivered REAL, quantity_accepted REAL, quantity_rejected REAL, unit_cost INTEGER, total_cost INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_lots (id INTEGER PRIMARY KEY AUTOINCREMENT, stock_item_id INTEGER, goods_receipt_line_id INTEGER, lot_number TEXT, expires_on TEXT, quantity_remaining REAL, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE supplier_invoices (id INTEGER PRIMARY KEY AUTOINCREMENT, supplier_id INTEGER, purchase_order_id INTEGER, number TEXT, invoice_date TEXT, due_date TEXT, charge_account TEXT, label TEXT, amount_ttc INTEGER, amount_ht INTEGER, amount_vat INTEGER, tax_rate_code TEXT, withholding_basis_points INTEGER DEFAULT 0, withholding_amount INTEGER DEFAULT 0, net_payable INTEGER, posted_at TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_requisitions (id INTEGER PRIMARY KEY AUTOINCREMENT, number TEXT UNIQUE, department TEXT, status TEXT, purpose TEXT, requested_by INTEGER, reviewed_by INTEGER, reviewed_at TEXT, delivered_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_requisition_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, stock_requisition_id INTEGER, stock_item_id INTEGER, quantity_requested REAL, quantity_issued REAL DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_transfers (id INTEGER PRIMARY KEY AUTOINCREMENT, number TEXT UNIQUE, service_store_id INTEGER, status TEXT, transferred_at TEXT, total_value INTEGER, transferred_by INTEGER, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_transfer_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, stock_transfer_id INTEGER, stock_item_id INTEGER, quantity REAL, unit_cost INTEGER, total_cost INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE external_issues (id INTEGER PRIMARY KEY AUTOINCREMENT, number TEXT UNIQUE, reason TEXT, status TEXT, issued_at TEXT, beneficiary_name TEXT, beneficiary_phone TEXT, total_value INTEGER, issued_by INTEGER, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE external_issue_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, external_issue_id INTEGER, stock_item_id INTEGER, quantity REAL, unit_cost INTEGER, total_cost INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_counts (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT UNIQUE, status TEXT, count_date TEXT, notes TEXT, total_theoretical_value INTEGER, total_counted_value INTEGER, variance_value INTEGER, loss_value INTEGER, surplus_value INTEGER, opened_by INTEGER, closed_by INTEGER, closed_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_count_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, stock_count_id INTEGER, stock_item_id INTEGER, theoretical_quantity REAL, counted_quantity REAL, variance_quantity REAL, unit_cost INTEGER, theoretical_value INTEGER, counted_value INTEGER, variance_value INTEGER, reason TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_menu_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, point_of_sale_id INTEGER, name TEXT, description TEXT, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_menu_items (id INTEGER PRIMARY KEY AUTOINCREMENT, point_of_sale_id INTEGER, restaurant_menu_category_id INTEGER, name TEXT, image_path TEXT, price INTEGER, type TEXT, meal_services TEXT, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_pantry_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, point_of_sale_id INTEGER, name TEXT, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_pantry_items (id INTEGER PRIMARY KEY AUTOINCREMENT, point_of_sale_id INTEGER, restaurant_pantry_category_id INTEGER, stock_item_id INTEGER, name TEXT, unit TEXT, is_prepared INTEGER DEFAULT 0, purchase_conversion REAL, purchase_price INTEGER, current_stock REAL, min_stock REAL, cost_price INTEGER, average_cost INTEGER, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_recipes (id INTEGER PRIMARY KEY AUTOINCREMENT, point_of_sale_id INTEGER, restaurant_menu_item_id INTEGER, produces_pantry_item_id INTEGER, name TEXT, type TEXT, yield_quantity REAL, notes TEXT, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_recipe_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, restaurant_recipe_id INTEGER, restaurant_pantry_item_id INTEGER, quantity REAL, waste_percent REAL, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_bar_drinks (id INTEGER PRIMARY KEY AUTOINCREMENT, restaurant_menu_item_id INTEGER, point_of_sale_id INTEGER, serving_mode TEXT, lines TEXT, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_bar_bottles (id INTEGER PRIMARY KEY AUTOINCREMENT, service_store_id INTEGER, stock_item_id INTEGER, capacity_ml INTEGER, remaining_ml INTEGER, opening_cost INTEGER, opened_by INTEGER, opening_key TEXT UNIQUE, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_customer_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, point_of_sale_id INTEGER, table_number TEXT, covers INTEGER, order_type TEXT, is_complimentary INTEGER DEFAULT 0, customer_name TEXT, booking_id INTEGER, folio_item_id INTEGER, status TEXT, total_amount INTEGER, notes TEXT, placed_at TEXT, source TEXT, created_by INTEGER, assigned_server_id INTEGER, assigned_at TEXT, sent_to_kitchen_at TEXT, ready_at TEXT, served_at TEXT, payment_status TEXT, payment_method TEXT, amount_paid INTEGER, paid_at TEXT, paid_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_customer_order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, restaurant_customer_order_id INTEGER, restaurant_menu_item_id INTEGER, item_name TEXT, unit_price INTEGER, quantity INTEGER, item_total INTEGER, is_beverage INTEGER DEFAULT 0, station_status TEXT, kitchen_status TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_shifts (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, opened_at TEXT, closed_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_buffet_services (id INTEGER PRIMARY KEY AUTOINCREMENT, point_of_sale_id INTEGER, service_date TEXT, meal_service TEXT, adult_price INTEGER, child_price INTEGER, status TEXT, opened_by INTEGER, opened_at TEXT, closed_by INTEGER, closed_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_buffet_entries (id INTEGER PRIMARY KEY AUTOINCREMENT, restaurant_buffet_service_id INTEGER, point_of_sale_id INTEGER, adults INTEGER, children INTEGER, amount INTEGER, payment_method TEXT, recorded_by INTEGER, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_waste_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT UNIQUE, restaurant_pantry_item_id INTEGER, quantity REAL, unit_cost INTEGER, total_cost INTEGER, reason TEXT, department TEXT, notes TEXT, recorded_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_cuts (id INTEGER PRIMARY KEY AUTOINCREMENT, number TEXT UNIQUE, stock_item_id INTEGER, point_of_sale_id INTEGER, quantity REAL, unit_cost INTEGER, total_value INTEGER, cut_by INTEGER, cut_at TEXT, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE stock_cut_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, stock_cut_id INTEGER, restaurant_pantry_item_id INTEGER, label TEXT, quantity REAL, pantry_quantity REAL, value INTEGER, unit_cost REAL, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_banquets (id INTEGER PRIMARY KEY AUTOINCREMENT, point_of_sale_id INTEGER, reference TEXT UNIQUE, title TEXT, customer_id INTEGER, client_name TEXT, client_phone TEXT, client_email TEXT, booking_id INTEGER, event_date TEXT, start_time TEXT, end_time TEXT, space_id INTEGER, covers INTEGER, price_per_cover INTEGER, extras_amount INTEGER, total_amount INTEGER, deposit_required INTEGER, menu TEXT, menu_items TEXT, status TEXT, source TEXT, notes TEXT, created_by INTEGER, confirmed_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE restaurant_banquet_payments (id INTEGER PRIMARY KEY AUTOINCREMENT, restaurant_banquet_id INTEGER, reference TEXT, kind TEXT, amount INTEGER, payment_method TEXT, paid_by INTEGER, paid_at TEXT, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE shop_categories (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, description TEXT, sort_order INTEGER DEFAULT 0, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE shop_products (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_category_id INTEGER, name TEXT, price INTEGER, stock_quantity INTEGER, reorder_level INTEGER, sku TEXT, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE shop_orders (id INTEGER PRIMARY KEY AUTOINCREMENT, order_number TEXT UNIQUE, point_of_sale_id INTEGER, booking_id INTEGER, folio_item_id INTEGER, customer_id INTEGER, customer_name TEXT, total_items INTEGER, subtotal INTEGER, tax_amount INTEGER, total_amount INTEGER, payment_status TEXT, payment_method TEXT, paid_at TEXT, created_by INTEGER, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE shop_order_items (id INTEGER PRIMARY KEY AUTOINCREMENT, shop_order_id INTEGER, shop_product_id INTEGER, quantity INTEGER, unit_price INTEGER, item_total INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE housekeeping_teams (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT UNIQUE, code TEXT, notes TEXT, leader_id INTEGER, is_active INTEGER DEFAULT 1, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE housekeeping_team_user (id INTEGER PRIMARY KEY AUTOINCREMENT, housekeeping_team_id INTEGER, user_id INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE housekeeping_assignments (id INTEGER PRIMARY KEY AUTOINCREMENT, room_id INTEGER, housekeeping_team_id INTEGER, assigned_by INTEGER, started_by INTEGER, inspected_by INTEGER, status TEXT, kind TEXT, notes TEXT, assigned_at TEXT, started_at TEXT, completed_at TEXT, inspected_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE room_status_histories (id INTEGER PRIMARY KEY AUTOINCREMENT, room_id INTEGER, from_status TEXT, to_status TEXT, reason TEXT, changed_by INTEGER, changed_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE minibar_articles (id INTEGER PRIMARY KEY AUTOINCREMENT, stock_item_id INTEGER UNIQUE, name TEXT, price INTEGER, is_active INTEGER DEFAULT 1, sort_order INTEGER DEFAULT 0, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE minibar_standards (id INTEGER PRIMARY KEY AUTOINCREMENT, room_type_id INTEGER, minibar_article_id INTEGER, quantity INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE room_minibar_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, room_id INTEGER, minibar_article_id INTEGER, standard_quantity INTEGER, quantity INTEGER, unit_cost INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE minibar_checks (id INTEGER PRIMARY KEY AUTOINCREMENT, room_id INTEGER, booking_id INTEGER, housekeeping_assignment_id INTEGER, occasion TEXT, billing TEXT, total_amount INTEGER, user_id INTEGER, checked_at TEXT, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE minibar_check_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, minibar_check_id INTEGER, minibar_article_id INTEGER, label TEXT, quantity_before INTEGER, consumed INTEGER, unit_price INTEGER, total_price INTEGER, unit_cost INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE minibar_restocks (id INTEGER PRIMARY KEY AUTOINCREMENT, room_id INTEGER, service_store_id INTEGER, booking_id INTEGER, reason TEXT, total_cost INTEGER, user_id INTEGER, restocked_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE technician_specialties (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, specialty TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE maintenance_requests (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT UNIQUE, status TEXT, priority TEXT, specialty TEXT, room_id INTEGER, location TEXT, title TEXT, description TEXT, department TEXT, source TEXT, housekeeping_assignment_id INTEGER, requested_by INTEGER, room_blocked INTEGER DEFAULT 0, reopened_count INTEGER DEFAULT 0, assigned_to INTEGER, assigned_by INTEGER, assigned_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE maintenance_request_events (id INTEGER PRIMARY KEY AUTOINCREMENT, maintenance_request_id INTEGER, user_id INTEGER, event TEXT, notes TEXT, created_at TEXT)',
            'CREATE TABLE cash_register_sessions (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, module TEXT, opened_at TEXT, closed_at TEXT, opening_amount INTEGER, theoretical_closing_amount INTEGER, actual_closing_amount INTEGER, discrepancy_amount INTEGER, notes TEXT, closing_notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE cash_register_disbursements (id INTEGER PRIMARY KEY AUTOINCREMENT, cash_register_session_id INTEGER, user_id INTEGER, amount INTEGER, reason TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE cash_register_activities (id INTEGER PRIMARY KEY AUTOINCREMENT, cash_register_session_id INTEGER, user_id INTEGER, action TEXT, description TEXT, amount INTEGER, payment_method TEXT, occurred_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE shift_handovers (id INTEGER PRIMARY KEY AUTOINCREMENT, module TEXT, status TEXT, from_user_id INTEGER, from_session_id INTEGER, handed_amount INTEGER, instructions TEXT, handed_at TEXT, to_user_id INTEGER, to_session_id INTEGER, received_amount INTEGER, discrepancy_amount INTEGER, taken_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, occurred_at TEXT, category TEXT, label TEXT, amount INTEGER, payment_method TEXT, recorded_by INTEGER, notes TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE budget_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, year INTEGER, center TEXT, nature TEXT, status TEXT, m1 INTEGER, m2 INTEGER, m3 INTEGER, m4 INTEGER, m5 INTEGER, m6 INTEGER, m7 INTEGER, m8 INTEGER, m9 INTEGER, m10 INTEGER, m11 INTEGER, m12 INTEGER, validated_by INTEGER, validated_at TEXT, updated_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE forecast_lines (id INTEGER PRIMARY KEY AUTOINCREMENT, year INTEGER, center TEXT, nature TEXT, status TEXT, m1 INTEGER, m2 INTEGER, m3 INTEGER, m4 INTEGER, m5 INTEGER, m6 INTEGER, m7 INTEGER, m8 INTEGER, m9 INTEGER, m10 INTEGER, m11 INTEGER, m12 INTEGER, validated_by INTEGER, validated_at TEXT, updated_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE hr_employees (id INTEGER PRIMARY KEY AUTOINCREMENT, matricule TEXT UNIQUE, user_id INTEGER UNIQUE, department_id INTEGER, work_regime_id INTEGER, first_name TEXT, last_name TEXT, gender TEXT, birth_date TEXT, birth_place TEXT, nationality TEXT, national_id_number TEXT, cnps_number TEXT, personal_email TEXT, phone TEXT, job_title TEXT, status TEXT, hired_at TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE hr_employment_periods (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER, department_id INTEGER, job_title TEXT, started_at TEXT, is_current INTEGER DEFAULT 1, created_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE hr_contracts (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER, employment_period_id INTEGER, contract_type TEXT, reference TEXT, job_title TEXT, department_id INTEGER, starts_at TEXT, ends_at TEXT, effective_at TEXT, base_salary_cents INTEGER, status TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE hr_documents (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER)',
            'CREATE TABLE hr_employee_histories (id INTEGER PRIMARY KEY AUTOINCREMENT, employee_id INTEGER, event_type TEXT, effective_at TEXT, summary TEXT, actor_id INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE discussion_conversations (id INTEGER PRIMARY KEY AUTOINCREMENT, title TEXT, is_group INTEGER DEFAULT 0, created_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE discussion_conversation_user (id INTEGER PRIMARY KEY AUTOINCREMENT, discussion_conversation_id INTEGER, user_id INTEGER, is_admin INTEGER DEFAULT 0, last_read_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE discussion_messages (id INTEGER PRIMARY KEY AUTOINCREMENT, conversation_id INTEGER, user_id INTEGER, body TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER, event_type TEXT, action TEXT, module TEXT, ip_address TEXT, payload TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE recovery_cases (id INTEGER PRIMARY KEY AUTOINCREMENT, reference TEXT UNIQUE, type TEXT, title TEXT, source_system TEXT, timezone TEXT, cutover_at TEXT, period_start_at TEXT, period_end_at TEXT, services TEXT, status TEXT, reference_totals TEXT, notes TEXT, created_by INTEGER, validated_by INTEGER, validated_at TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE recovery_registers (id INTEGER PRIMARY KEY AUTOINCREMENT, recovery_case_id INTEGER, service TEXT, source_name TEXT, series_code TEXT, expected_start_number INTEGER, expected_end_number INTEGER, expected_count INTEGER, created_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE recovery_items (id INTEGER PRIMARY KEY AUTOINCREMENT, recovery_case_id INTEGER, recovery_register_id INTEGER, service TEXT, document_type TEXT, source_origin TEXT, external_reference TEXT, content_hash TEXT, real_occurred_at TEXT, business_date TEXT, accounting_date TEXT, paper_author_name TEXT, entered_by INTEGER, validated_by INTEGER, validated_at TEXT, applied_by INTEGER, applied_at TEXT, amount_cents INTEGER, deposit_cents INTEGER, cash_handling TEXT, status TEXT, payload TEXT, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE recovery_attachments (id INTEGER PRIMARY KEY AUTOINCREMENT, recovery_case_id INTEGER)',
            'CREATE TABLE recovery_mappings (id INTEGER PRIMARY KEY AUTOINCREMENT, source_origin TEXT, mapping_type TEXT, external_key TEXT, internal_id TEXT, internal_label TEXT, created_by INTEGER, created_at TEXT, updated_at TEXT)',
            'CREATE TABLE recovery_archives (id INTEGER PRIMARY KEY AUTOINCREMENT, recovery_case_id INTEGER, recovery_item_id INTEGER, source_origin TEXT, document_type TEXT, external_number TEXT, document_date TEXT, third_party_name TEXT, total_cents INTEGER, paid_cents INTEGER, tax_cents INTEGER, payment_status TEXT, archived_by INTEGER, created_at TEXT, updated_at TEXT)',
        ];

        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }

        // Référentiels socles présents dans toute base migrée wetchah_app
        $pdo->exec("INSERT INTO departments (code, slug, name, work_regime_id) VALUES
            ('DIR','direction','Direction Générale',1),
            ('REC','reception','Réception & Hébergement',2),
            ('RES','restaurant','Restauration & Bar',2),
            ('HEB','housekeeping','Étages & Lingerie',2),
            ('FIN','comptabilite_finance','Comptabilité & Finance',1),
            ('TEC','technique_maintenance','Technique & Maintenance',2),
            ('ACH','achats','Achats',1),
            ('ECO','economat','Économat',1),
            ('BOU','boutique','Boutique',2),
            ('RH','ressources_humaines','Ressources Humaines',1)");

        $pdo->exec("INSERT INTO work_regimes (id, name, mode, is_default, is_active) VALUES
            (1,'Bureau fixe','fixed',0,1),
            (2,'Roulement 2x8','shift',1,1)");

        $pdo->exec("INSERT INTO work_shifts (work_regime_id, name, starts_at, sort_order, is_active) VALUES
            (2,'Matin','07:00',1,1),
            (2,'Nuit','19:00',2,1)");

        $roles = [
            'manager', 'finance_manager', 'controller', 'accountant', 'auditor',
            'supervisor', 'reception_chief', 'reception', 'restaurant_manager',
            'restaurant_chief', 'restaurant_staff', 'restaurant_barman', 'cashier',
            'shop_manager', 'shop_cashier', 'housekeeping_leader',
            'housekeeping_supervisor', 'housekeeping_staff', 'tech_manager',
            'technician', 'purchasing_manager', 'econome', 'storekeeper', 'chef',
            'sommelier', 'night_auditor', 'hr_manager',
        ];
        $stmtRole = $pdo->prepare('INSERT INTO roles (slug, name, description) VALUES (?, ?, ?)');
        foreach ($roles as $r) {
            $stmtRole->execute([$r, ucfirst($r), 'Rôle '.$r]);
        }

        $pdo->exec("INSERT INTO stock_units (name, abbreviation) VALUES
            ('Pièce','pcs'),('Kilogramme','kg'),('Gramme','g'),('Litre','L'),
            ('Bouteille','btl'),('Carton','ctn'),('Bidon','bdn'),('Flacon','flc')");

        return $pdo;
    }
}
