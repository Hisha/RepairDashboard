RepairDashboard schema catalog

Read-only SELECT on database RepairDashboard. Do not query information_schema, SHOW TABLES, SHOW COLUMNS, DESCRIBE, or SHOW CREATE. Do not think "let me check the schema". Use the exact snake_case names below and go straight to SELECT. Prefer COUNT/SUM/GROUP BY/LIMIT 50. Never SELECT * on large tables. Navy FY starts 1 Oct (FY2026 = 2025-10-01..2026-09-30). Answer with numbers plus a short summary; name the table.

Open backorders = cav_requisitions WHERE status = 'BACKORDERED' only. Do not LIKE '%BACKORDER%' (that also matches closed B/O SHIPPED). Canceled = CANCELED or CANCELLED. The view cav_requisitions is UNION ALL of north+south+historic; its id is not unique — do not COUNT(DISTINCT id) on the view.

Shared columns: niin; part = primarypartno/part_number/part; nomen = nomen/nomenclature/description; condition = materialcode (A/D/F/G); program = subgrouptype on inventory/receipts/repairs/shipments, program on CAV; onhandqty; transactiondate; issuelocation = site on shipments. Join NIINs across inventory, cav_requisitions, LMS21Data, shipments.

CAV status exact strings: SHIPPED, CANCELED, B/O SHIPPED (closed), NIIN CHANGE, BACKORDERED (open), CANCELLED, PICK UP, AT ATFP, PENDING, PMO PICK UP, HAND DELIVER.

Intent → table:





open/current BO, BO list, top BO NIINs → cav_requisitions WHERE status='BACKORDERED'



all reqs, fill rate, CASREP/RT, YTD, canceled, NIIN-change, B/O shipped → cav_requisitions (filter status/date_recv/priority)



one site only → cav_requisitions_north or cav_requisitions_south (same cols); historic → cav_requisitions_historic



shipments / qty shipped / FY ships → shipments



TCN, TMR, tracking, delivery → shipment_tracking



on-hand, condition, bins → inventory (canes_inventory / batteries same shape if named)



receipts → receipts



repairs / WO / serial / hours → repairs; parts installed on a WO → installed



procurements / PO / contract → procurements



drive destruction → drive_destruction_log (Completed)



DRMO → drmo view



COG/LRC/std price → LMS21Data; COSAL/EDL/EL1 → lms21_edl_el1



program aliases → SYS_program_mapping (reqs/ships) or SYS_repair_program_mapping (repairs) No survival_rates table — derive from txn tables. Skip SystemSettings, SYS_excellist, SYS_last_update, SYS_powerpoint_filler, drive_destruction_audit.

Tables (columns):





cav_requisitions VIEW ~80k (prefer unless user names a site): id, program, date_recv, date_shipped (DATE; prefer over varchar ship_date), command, req_number, priority, priority_code, niin, part_number, nomen, qty, item_cost, status, notes, response_time, goal_days, on_time, mode, shipping_priority, tcn_number, tmr_number, dims, weight, shipping_cost, rcdn, gto_custody, ship_date, final_ship_mode, tracking_number, delivery_date, signature, shipment_notes. No location col — site = which base table. north ~49k / south ~4.5k / historic ~27k, same cols, id PK on each physical table.



shipments ~48k: id, transactiondate, primarypartno, description, niin, qty, subgrouptype, materialcode, issuelocation, docno



shipment_tracking ~37k: id, date, documentnumber, command, mode, shippingpriority, tcnnumber, tmrnumber, dims, weight, cost, rcdn, cavdate, gtocustody, shipdate, finalshipmode, trackingnumber, deliverydate, signature, notes



receipts ~43k: id, transactiondate, primarypartno, description, niin, qty, subgrouptype, materialcode



repairs ~24k: id, transactiondate, wono, partnotobuild, niin, unitprice, serialno, subgrouptype, materialcode, hours, technicalpocname, problem, correctiveaction



installed ~9k: id, createdate, wono, parentpart, partinstalled, partnomen, qtyinstalled, partcost



inventory ~9k (row-per-part, not pivoted A/D/F/G): id, primarypartno, description, niin, materialcode, onhandqty, subgrouptype, purposecode, storagebin, averageprice. Siblings: canes_inventory (+averageprice), batteries (no averageprice)



procurements: id, folder, program, request_date, niin, part, manufacturer, nomen, purchase_type, qty_requested, requested_by, status, purchase_vehicle, item_cost, extended_cost, quote_request_date, date_submitted, contract_num, clin_num, quote_num, po_num, qty_ordered, award_date, edd_date, receive_date, comments



drive_destruction_log: id, part_number, serial_number, niin, description, quantity, destruction_method (Degauss/Punch/Both/Shredded), destruction_date, destroyer_name, witness_name, status (Pending/Partially Signed/Completed/Voided), notes, created_at, created_by



drmo VIEW: date, document_number, niin, part, nomenclature, qty, unit_price, program. Bases drmo_inventory / drmo_noninventory (noninventory adds nsn; niin generated)



LMS21Data unique niin: id, niin, cog, lrc, std_price



lms21_edl_el1: apl, stlnr, niin (prefer over typo col niiin), nomen, nomen_niin, qty, zzstd, zzcog, fsc, lms_cat, bomtype, smr1, smr2, smr5, cosal, log_sup_stat



SYS_program_mapping: source_program PK, normalized_program, north_south. SYS_repair_program_mapping same shape.



battery_853_labels: id, build_date, next_charge_date, life_end_date, serial unique, created_at

Open BO count (run as-is when asked): SELECT COUNT(*) AS open_backorders, COALESCE(SUM(qty),0) AS open_qty FROM cav_requisitions WHERE status = 'BACKORDERED';
