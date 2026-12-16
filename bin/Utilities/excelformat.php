<?php

class excelformat
{
    public static function getConfig(string $excelKey): ?array
    {
        $formats = [
            
            'Batteries' => [
                'table_name' => 'batteries',
                'sheet_name' => 'Report',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'PRIMARYPARTNO',
                    'DESCRIPTION',
                    'NIIN',
                    'MATERIALCODE',
                    'ONHANDQTY',
                    'SUBGROUPTYPE',
                    'PURPOSECODE',
                    'STORAGEBIN'
                ],
                
                'db_columns' => [
                    'primarypartno',
                    'description',
                    'niin',
                    'materialcode',
                    'onhandqty',
                    'subgrouptype',
                    'purposecode',
                    'storagebin'
                ],
                
                'required_columns' => [
                    'primarypartno',
                    'materialcode',
                    'onhandqty',
                    'subgrouptype',
                    'purposecode',
                    'storagebin'
                ],
                
                'column_types' => [
                    'primarypartno'   => 'string',
                    'description' => 'string',
                    'niin'   => 'string',
                    'materialcode'       => 'string',
                    'onhandqty'    => 'int',
                    'subgrouptype'   => 'string',
                    'purposecode'       => 'string',
                    'storagebin'    => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `batteries` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `primarypartno` VARCHAR(100) NOT NULL,
                        `description` VARCHAR(255) NULL,
                        `niin` VARCHAR(12) NULL,
                        `materialcode` VARCHAR(2) NOT NULL,
                        `onhandqty` INT(11) NOT NULL,
                        `subgrouptype` VARCHAR(50) NOT NULL,
                        `purposecode` VARCHAR(2) NOT NULL,
                        `storagebin` VARCHAR(50) NOT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'CANES_Inventory' => [
                'table_name' => 'canes_inventory',
                'sheet_name' => 'Report',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'PRIMARYPARTNO',
                    'DESCRIPTION',
                    'NIIN',
                    'MATERIALCODE',
                    'ONHANDQTY',
                    'SUBGROUPTYPE',
                    'PURPOSECODE',
                    'STORAGEBIN',
                    'AVERAGEPRICE'
                ],
                
                'db_columns' => [
                    'primarypartno',
                    'description',
                    'niin',
                    'materialcode',
                    'onhandqty',
                    'subgrouptype',
                    'purposecode',
                    'storagebin',
                    'averageprice'
                ],
                
                'required_columns' => [
                    'primarypartno',
                    'materialcode',
                    'onhandqty',
                    'subgrouptype',
                    'purposecode',
                    'storagebin'
                ],
                
                'column_types' => [
                    'primarypartno'   => 'string',
                    'description' => 'string',
                    'niin'   => 'string',
                    'materialcode'       => 'string',
                    'onhandqty'    => 'int',
                    'subgrouptype'   => 'string',
                    'purposecode'       => 'string',
                    'storagebin'    => 'string',
                    'averageprice'  => 'decimal'
                ],
                
                'create_sql' => "
                    CREATE TABLE `canes_inventory` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `primarypartno` VARCHAR(100) NOT NULL,
                        `description` VARCHAR(255) NULL,
                        `niin` VARCHAR(12) NULL,
                        `materialcode` VARCHAR(2) NOT NULL,
                        `onhandqty` INT(11) NOT NULL,
                        `subgrouptype` VARCHAR(50) NOT NULL,
                        `purposecode` VARCHAR(2) NOT NULL,
                        `storagebin` VARCHAR(50) NOT NULL,
                        `averageprice` DECIMAL(12,2) NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'CAV REQUISITIONS' => [
                'table_name' => 'cav_requisitions_north',
                'sheet_name' => 'DATA Sheet',
                'updatefield' => 'CAVS',
                
                'headers' => [
                    'Program',
                    'DATE RECVD',
                    'CAV SHIPPED',
                    'COMMAND',
                    'REQ #',
                    'PRIORITY',
                    'PRI CD',
                    'NIIN',
                    'PART #',
                    'NOMEN',
                    'QTY',
                    'ITEM COST',
                    'STATUS',
                    'NOTES',
                    'MODE',
                    'SHIPPING PRIORITY',
                    'TCN #',
                    'TMR #',
                    'DIMS',
                    'WEIGHT',
                    'SHIPPING COST',
                    'RCDN',
                    'GTO CUSTODY',
                    'SHIP DATE',
                    'FINAL SHIP MODE',
                    'TRACKING #',
                    'DELIVERY DATE',
                    'SIGNATURE',
                    'Shipment Notes'
                ],
                
                'db_columns' => [
                    'program',
                    'date_recv',
                    'date_shipped',
                    'command',
                    'req_number',
                    'priority',
                    'priority_code',
                    'niin',
                    'part_number',
                    'nomen',
                    'qty',
                    'item_cost',
                    'status',
                    'notes',
                    'mode',
                    'shipping_priority',
                    'tcn_number',
                    'tmr_number',
                    'dims',
                    'weight',
                    'shipping_cost',
                    'rcdn',
                    'gto_custody',
                    'ship_date',
                    'final_ship_mode',
                    'tracking_number',
                    'delivery_date',
                    'signature',
                    'shipment_notes'
                ],
                
                'required_columns' => [
                    'program',
                    'date_recv',
                    'req_number',
                    'priority',
                    'priority_code',
                    'niin',
                    'part_number',
                    'qty',
                    'status'
                ],
                
                'column_types' => [
                    'program'    => 'string',
                    'date_recv'    => 'date',
                    'date_shipped'    => 'date',
                    'command'    => 'string',
                    'req_number'    => 'string',
                    'priority'    => 'string',
                    'priority_code'     => 'string',
                    'niin'    => 'string',
                    'part_number'    => 'string',
                    'nomen'    => 'string',
                    'qty'    => 'int',
                    'item_cost'    => 'decimal',
                    'status'    => 'string',
                    'notes'    => 'string',
                    'mode'    => 'string',
                    'shipping_priority'    => 'string',
                    'tcn_number'    => 'string',
                    'tmr_number'    => 'string',
                    'dims'    => 'string',
                    'weight'    => 'string',
                    'shipping_cost'    => 'string',
                    'rcdn'    => 'string',
                    'gto_custody'    => 'string',
                    'ship_date'    => 'string',
                    'final_ship_mode'    => 'string',
                    'tracking_number'    => 'string',
                    'delivery_date'    => 'string',
                    'signature'    => 'string',
                    'shipment_notes'    => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `cav_requisitions_north` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `program` VARCHAR(100) NOT NULL,
                        `date_recv` DATE NOT NULL,
                        `date_shipped` DATE NULL,
                        `command` VARCHAR(100) NULL,
                        `req_number` VARCHAR(100) NOT NULL,
                        `priority` VARCHAR(50) NOT NULL,
                        `priority_code` VARCHAR(2) NOT NULL,
                        `niin` VARCHAR(12) NOT NULL,
                        `part_number` VARCHAR(100) NOT NULL,
                        `nomen` VARCHAR(150) NULL,
                        `qty` INT(11) NOT NULL,
                        `item_cost` DECIMAL(12,2) NULL,
                        `status` VARCHAR(100) NOT NULL,
                        `notes` VARCHAR(255) NULL,
                        `response_time` INT NULL,
                        `goal_days` INT NULL,
                        `on_time` TINYINT NULL,
                        `mode` VARCHAR(150) NULL,
                        `shipping_priority` VARCHAR(150) NULL,
                        `tcn_number` VARCHAR(150) NULL,
                        `tmr_number` VARCHAR(150) NULL,
                        `dims` VARCHAR(150) NULL,
                        `weight` VARCHAR(150) NULL,
                        `shipping_cost` VARCHAR(150) NULL,
                        `rcdn` VARCHAR(150) NULL,
                        `gto_custody` VARCHAR(150) NULL,
                        `ship_date` VARCHAR(150) NULL,
                        `final_ship_mode` VARCHAR(150) NULL,
                        `tracking_number` VARCHAR(150) NULL,
                        `delivery_date` VARCHAR(150) NULL,
                        `signature` VARCHAR(150) NULL,
                        `shipment_notes` TEXT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'CAV REQUISITIONS 2014_2019' => [
                'table_name' => 'cav_requisitions_historic',
                'sheet_name' => 'Sheet1',
                'updatefield' => 'CAVS',
                
                'headers' => [
                    'Program',
                    'DATE RECVD',
                    'DATE SHIPPED',
                    'COMMAND',
                    'REQ #',
                    'PRIORITY',
                    'PRI CD',
                    'NIIN',
                    'PART #',
                    'NOMEN',
                    'QTY',
                    'ITEM COST',
                    'STATUS',
                    'NOTES',
                    'MODE',
                    'SHIPPING PRIORITY',
                    'TCN #',
                    'TMR #',
                    'DIMS',
                    'WEIGHT',
                    'SHIPPING COST',
                    'RCDN',
                    'GTO CUSTODY',
                    'SHIP DATE',
                    'FINAL SHIP MODE',
                    'TRACKING #',
                    'DELIVERY DATE',
                    'SIGNATURE',
                    'Shipment Notes'
                ],
                
                'db_columns' => [
                    'program',
                    'date_recv',
                    'date_shipped',
                    'command',
                    'req_number',
                    'priority',
                    'priority_code',
                    'niin',
                    'part_number',
                    'nomen',
                    'qty',
                    'item_cost',
                    'status',
                    'notes',
                    'mode',
                    'shipping_priority',
                    'tcn_number',
                    'tmr_number',
                    'dims',
                    'weight',
                    'shipping_cost',
                    'rcdn',
                    'gto_custody',
                    'ship_date',
                    'final_ship_mode',
                    'tracking_number',
                    'delivery_date',
                    'signature',
                    'shipment_notes'
                ],
                
                'required_columns' => [
                    'program',
                    'date_recv',
                    'req_number',
                    'priority',
                    'priority_code',
                    'niin',
                    'part_number',
                    'qty',
                    'status'
                ],
                
                'column_types' => [
                    'program'    => 'string',
                    'date_recv'    => 'date',
                    'date_shipped'    => 'date',
                    'command'    => 'string',
                    'req_number'    => 'string',
                    'priority'    => 'string',
                    'priority_code'     => 'string',
                    'niin'    => 'string',
                    'part_number'    => 'string',
                    'nomen'    => 'string',
                    'qty'    => 'int',
                    'item_cost'    => 'decimal',
                    'status'    => 'string',
                    'notes'    => 'string',
                    'mode'    => 'string',
                    'shipping_priority'    => 'string',
                    'tcn_number'    => 'string',
                    'tmr_number'    => 'string',
                    'dims'    => 'string',
                    'weight'    => 'string',
                    'shipping_cost'    => 'string',
                    'rcdn'    => 'string',
                    'gto_custody'    => 'string',
                    'ship_date'    => 'string',
                    'final_ship_mode'    => 'string',
                    'tracking_number'    => 'string',
                    'delivery_date'    => 'string',
                    'signature'    => 'string',
                    'shipment_notes'    => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `cav_requisitions_historic` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `program` VARCHAR(100) NOT NULL,
                        `date_recv` DATE NOT NULL,
                        `date_shipped` DATE NULL,
                        `command` VARCHAR(100) NULL,
                        `req_number` VARCHAR(100) NOT NULL,
                        `priority` VARCHAR(50) NOT NULL,
                        `priority_code` VARCHAR(2) NOT NULL,
                        `niin` VARCHAR(12) NOT NULL,
                        `part_number` VARCHAR(100) NOT NULL,
                        `nomen` VARCHAR(150) NULL,
                        `qty` INT(11) NOT NULL,
                        `item_cost` DECIMAL(12,2) NULL,
                        `status` VARCHAR(100) NOT NULL,
                        `notes` VARCHAR(255) NULL,
                        `response_time` INT NULL,
                        `goal_days` INT NULL,
                        `on_time` TINYINT NULL,
                        `mode` VARCHAR(150) NULL,
                        `shipping_priority` VARCHAR(150) NULL,
                        `tcn_number` VARCHAR(150) NULL,
                        `tmr_number` VARCHAR(150) NULL,
                        `dims` VARCHAR(150) NULL,
                        `weight` VARCHAR(150) NULL,
                        `shipping_cost` VARCHAR(150) NULL,
                        `rcdn` VARCHAR(150) NULL,
                        `gto_custody` VARCHAR(150) NULL,
                        `ship_date` VARCHAR(150) NULL,
                        `final_ship_mode` VARCHAR(150) NULL,
                        `tracking_number` VARCHAR(150) NULL,
                        `delivery_date` VARCHAR(150) NULL,
                        `signature` VARCHAR(150) NULL,
                        `shipment_notes` TEXT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'CAV REQUISITIONS SOUTH' => [
                'table_name' => 'cav_requisitions_south',
                'sheet_name' => 'DATA Sheet',
                'updatefield' => 'CAVS',
                
                'headers' => [
                    'Program',
                    'DATE RECVD',
                    'CAV SHIPPED',
                    'COMMAND',
                    'REQ #',
                    'PRIORITY',
                    'PRI CD',
                    'NIIN',
                    'PART #',
                    'NOMEN',
                    'QTY',
                    'ITEM COST',
                    'STATUS',
                    'NOTES',
                    'MODE',
                    'SHIPPING PRIORITY',
                    'TCN #',
                    'TMR #',
                    'DIMS',
                    'WEIGHT',
                    'SHIPPING COST',
                    'RCDN',
                    'GTO CUSTODY',
                    'SHIP DATE',
                    'FINAL SHIP MODE',
                    'TRACKING #',
                    'DELIVERY DATE',
                    'SIGNATURE',
                    'Shipment Notes'
                ],
                
                'db_columns' => [
                    'program',
                    'date_recv',
                    'date_shipped',
                    'command',
                    'req_number',
                    'priority',
                    'priority_code',
                    'niin',
                    'part_number',
                    'nomen',
                    'qty',
                    'item_cost',
                    'status',
                    'notes',
                    'mode',
                    'shipping_priority',
                    'tcn_number',
                    'tmr_number',
                    'dims',
                    'weight',
                    'shipping_cost',
                    'rcdn',
                    'gto_custody',
                    'ship_date',
                    'final_ship_mode',
                    'tracking_number',
                    'delivery_date',
                    'signature',
                    'shipment_notes'
                ],
                
                'required_columns' => [
                    'program',
                    'date_recv',
                    'req_number',
                    'priority_code',
                    'priority',
                    'niin',
                    'part_number',
                    'qty',
                    'status'
                ],
                
                'column_types' => [
                    'program'    => 'string',
                    'date_recv'    => 'date',
                    'date_shipped'    => 'date',
                    'command'    => 'string',
                    'req_number'    => 'string',
                    'priority'    => 'string',
                    'priority_code'     => 'string',
                    'niin'    => 'string',
                    'part_number'    => 'string',
                    'nomen'    => 'string',
                    'qty'    => 'int',
                    'item_cost'    => 'decimal',
                    'status'    => 'string',
                    'notes'    => 'string',
                    'mode'    => 'string',
                    'shipping_priority'    => 'string',
                    'tcn_number'    => 'string',
                    'tmr_number'    => 'string',
                    'dims'    => 'string',
                    'weight'    => 'string',
                    'shipping_cost'    => 'string',
                    'rcdn'    => 'string',
                    'gto_custody'    => 'string',
                    'ship_date'    => 'string',
                    'final_ship_mode'    => 'string',
                    'tracking_number'    => 'string',
                    'delivery_date'    => 'string',
                    'signature'    => 'string',
                    'shipment_notes'    => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `cav_requisitions_south` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `program` VARCHAR(100) NOT NULL,
                        `date_recv` DATE NOT NULL,
                        `date_shipped` DATE NULL,
                        `command` VARCHAR(100) NULL,
                        `req_number` VARCHAR(100) NOT NULL,
                        `priority` VARCHAR(50) NOT NULL,
                        `priority_code` VARCHAR(2) NOT NULL,
                        `niin` VARCHAR(12) NOT NULL,
                        `part_number` VARCHAR(100) NOT NULL,
                        `nomen` VARCHAR(150) NULL,
                        `qty` INT(11) NOT NULL,
                        `item_cost` DECIMAL(12,2) NULL,
                        `status` VARCHAR(100) NOT NULL,
                        `notes` VARCHAR(255) NULL,
                        `response_time` INT NULL,
                        `goal_days` INT NULL,
                        `on_time` TINYINT NULL,
                        `mode` VARCHAR(150) NULL,
                        `shipping_priority` VARCHAR(150) NULL,
                        `tcn_number` VARCHAR(150) NULL,
                        `tmr_number` VARCHAR(150) NULL,
                        `dims` VARCHAR(150) NULL,
                        `weight` VARCHAR(150) NULL,
                        `shipping_cost` VARCHAR(150) NULL,
                        `rcdn` VARCHAR(150) NULL,
                        `gto_custody` VARCHAR(150) NULL,
                        `ship_date` VARCHAR(150) NULL,
                        `final_ship_mode` VARCHAR(150) NULL,
                        `tracking_number` VARCHAR(150) NULL,
                        `delivery_date` VARCHAR(150) NULL,
                        `signature` VARCHAR(150) NULL,
                        `shipment_notes` TEXT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'DRMO' => [
                'table_name' => 'drmo_inventory',
                'sheet_name' => 'Report',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'Date',
                    'Document Number',
                    'NIIN',
                    'Part',
                    'Nomenclature',
                    'QTY',
                    'Unit Price',
                    'Program'
                ],
                
                'db_columns' => [
                    'date',
                    'document_number',
                    'niin',
                    'part',
                    'nomenclature',
                    'qty',
                    'unit_price',
                    'program'
                ],
                
                'required_columns' => [
                    'date',
                    'document_number',
                    'part',
                    'program'
                ],
                
                'column_types' => [
                    'date'   => 'date',
                    'document_number' => 'string',
                    'niin'   => 'string',
                    'part'       => 'string',
                    'nomenclature'    => 'string',
                    'qty'   => 'int',
                    'unit_price'       => 'decimal',
                    'program'    => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `drmo_inventory` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `date` DATE NOT NULL,
                        `document_number` VARCHAR(255) NOT NULL,
                        `niin` VARCHAR(12) NULL,
                        `part` VARCHAR(100) NOT NULL,
                        `nomenclature` VARCHAR(255) NULL,
                        `qty` INT(11) NULL,
                        `unit_price` DECIMAL(12,2) NULL,
                        `program` VARCHAR(50) NOT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'DRMO NONInventory' => [
                'table_name' => 'drmo_noninventory',
                'sheet_name' => 'Report',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'REQUISITDATE',
                    'SUPPLYREQNO',
                    'NSN',
                    'PARTNO',
                    'DESCRIPTION',
                    'SHIPQTY',
                    'PRICE'
                ],
                
                'db_columns' => [
                    'date',
                    'document_number',
                    'nsn',
                    'part',
                    'nomenclature',
                    'qty',
                    'unit_price'
                ],
                
                'required_columns' => [
                    'date',
                    'document_number',
                    'part'
                ],
                
                'column_types' => [
                    'date'   => 'date',
                    'document_number' => 'string',
                    'nsn'   => 'string',
                    'part'       => 'string',
                    'nomenclature'    => 'string',
                    'qty'   => 'int',
                    'unit_price'       => 'decimal'
                ],
                
                'create_sql' => "
                    CREATE TABLE `drmo_noninventory` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `date` DATE NOT NULL,
                        `document_number` VARCHAR(255) NOT NULL,
                        `nsn` VARCHAR(50) NULL,
                        `niin` VARCHAR(12)
                            GENERATED ALWAYS AS (
                                CASE
                                    WHEN LENGTH(nsn) >= 9 THEN RIGHT(nsn, 9)
                                    ELSE nsn
                                END
                            ) STORED,
                        `part` VARCHAR(100) NOT NULL,
                        `nomenclature` VARCHAR(255) NULL,
                        `qty` INT(11) NULL,
                        `unit_price` DECIMAL(12,2) NULL,
                        `program` VARCHAR(50) NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'Installed' => [
                'table_name' => 'installed',
                'sheet_name' => 'Report',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'CREATEDATE',
                    'WONO',
                    'PARENTPART',
                    'PARTINSTALLED',
                    'PARTNOMEN',
                    'QTYINSTALLED',
                    'PARTCOST'
                ],
                
                'db_columns' => [
                    'createdate',
                    'wono',
                    'parentpart',
                    'partinstalled',
                    'partnomen',
                    'qtyinstalled',
                    'partcost'
                ],
                
                'required_columns' => [
                    'createdate',
                    'wono',
                    'parentpart',
                    'partinstalled'
                ],
                
                'column_types' => [
                    'createdate'   => 'date',
                    'wono' => 'string',
                    'parentpart'   => 'string',
                    'partinstalled'       => 'string',
                    'partnomen'    => 'string',
                    'qtyinstalled'   => 'int',
                    'partcost'       => 'decimal'
                ],
                
                'create_sql' => "
                    CREATE TABLE `installed` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `createdate` DATE NOT NULL,
                        `wono` VARCHAR(255) NOT NULL,
                        `parentpart` VARCHAR(100) NOT NULL,
                        `partinstalled` VARCHAR(100) NOT NULL,
                        `partnomen` VARCHAR(255) NULL,
                        `qtyinstalled` INT(11) NULL,
                        `partcost` DECIMAL(12,2) NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'Inventory' => [
                'table_name' => 'inventory',
                'sheet_name' => 'Report',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'PRIMARYPARTNO',
                    'DESCRIPTION',
                    'NIIN',
                    'MATERIALCODE',
                    'ONHANDQTY',
                    'SUBGROUPTYPE',
                    'PURPOSECODE',
                    'STORAGEBIN',
                    'AVERAGEPRICE'
                ],
                
                'db_columns' => [
                    'primarypartno',
                    'description',
                    'niin',
                    'materialcode',
                    'onhandqty',
                    'subgrouptype',
                    'purposecode',
                    'storagebin',
                    'averageprice'
                ],
                
                'required_columns' => [
                    'primarypartno',
                    'materialcode',
                    'onhandqty',
                    'subgrouptype',
                    'purposecode',
                    'storagebin'
                ],
                
                'column_types' => [
                    'primarypartno'   => 'string',
                    'description' => 'string',
                    'niin'   => 'string',
                    'materialcode'       => 'string',
                    'onhandqty'    => 'int',
                    'subgrouptype'   => 'string',
                    'purposecode'       => 'string',
                    'storagebin'    => 'string',
                    'averageprice'  => 'decimal'
                ],
                
                'create_sql' => "
                    CREATE TABLE `inventory` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `primarypartno` VARCHAR(100) NOT NULL,
                        `description` VARCHAR(255) NULL,
                        `niin` VARCHAR(12) NULL,
                        `materialcode` VARCHAR(2) NOT NULL,
                        `onhandqty` INT(11) NOT NULL,
                        `subgrouptype` VARCHAR(50) NOT NULL,
                        `purposecode` VARCHAR(2) NOT NULL,
                        `storagebin` VARCHAR(50) NOT NULL,
                        `averageprice` DECIMAL(12,2) NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'LMS 21 - EDL_EL1' => [
                'table_name' => 'lms21_edl_el1',
                'sheet_name' => 'Sheet1',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'apl',
                    'stlnr',
                    'niiin',
                    '#N/A',
                    'lms_cat',
                    'bomtype',
                    'zzacqadvice',
                    'zzlrcsitecd',
                    'nomen',
                    'rprbl_code_dt',
                    'zzorsi',
                    'niin',
                    'nomen_niin',
                    'actvy_code',
                    'zzcog',
                    'zzlrcstock',
                    'zzsmic',
                    'fsc',
                    'smr1',
                    'smr2',
                    'zzmaintcd',
                    'zzrepairco',
                    'smr5',
                    'qty',
                    'meins',
                    'zzstd',
                    'apl_ael_inde',
                    'cosal',
                    'log_sup_stat',
                    'tech_cog_code',
                    'sec_classn_code'
                ],
                
                'db_columns' => [
                    'apl',
                    'stlnr',
                    'niiin',
                    'iras_value',
                    'lms_cat',
                    'bomtype',
                    'zzacqadvice',
                    'zzlrcsitecd',
                    'nomen',
                    'rprbl_code_dt',
                    'zzorsi',
                    'niin',
                    'nomen_niin',
                    'actvy_code',
                    'zzcog',
                    'zzlrcstock',
                    'zzsmic',
                    'fsc',
                    'smr1',
                    'smr2',
                    'zzmaintcd',
                    'zzrepairco',
                    'smr5',
                    'qty',
                    'meins',
                    'zzstd',
                    'apl_ael_inde',
                    'cosal',
                    'log_sup_stat',
                    'tech_cog_code',
                    'sec_classn_code'
                ],
                
                'required_columns' => [
                    'apl',
                    'stlnr',
                    'niiin',
                    'nomen',
                    'niin',
                    'qty'
                ],
                
                'column_types' => [
                    'apl'              => 'string',
                    'stlnr'            => 'string',
                    'niiin'            => 'string',
                    'iras_value'       => 'decimal',
                    'lms_cat'          => 'string',
                    'bomtype'          => 'string',
                    'zzacqadvice'      => 'string',
                    'zzlrcsitecd'      => 'string',
                    'nomen'            => 'string',
                    'rprbl_code_dt'    => 'string',
                    'zzorsi'           => 'string',
                    'niin'             => 'string',
                    'nomen_niin'       => 'string',
                    'actvy_code'       => 'string',
                    'zzcog'            => 'string',
                    'zzlrcstock'       => 'string',
                    'zzsmic'           => 'string',
                    'fsc'              => 'string',
                    'smr1'             => 'string',
                    'smr2'             => 'string',
                    'zzmaintcd'        => 'string',
                    'zzrepairco'       => 'string',
                    'smr5'             => 'string',
                    'qty'              => 'int',
                    'meins'            => 'string',
                    'zzstd'            => 'decimal',
                    'apl_ael_inde'     => 'string',
                    'cosal'            => 'string',
                    'log_sup_stat'     => 'string',
                    'tech_cog_code'    => 'string',
                    'sec_classn_code'  => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `lms21_edl_el1` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `apl` VARCHAR(50) NOT NULL,
                        `stlnr` VARCHAR(50) NOT NULL,
                        `niiin` VARCHAR(12) NOT NULL,
                        `iras_value` DECIMAL(12,6) NULL,
                        `lms_cat` VARCHAR(10) NULL,
                        `bomtype` VARCHAR(50) NULL,
                        `zzacqadvice` VARCHAR(2) NULL,
                        `zzlrcsitecd` VARCHAR(2) NULL,
                        `nomen` VARCHAR(255) NOT NULL,
                        `rprbl_code_dt` VARCHAR(20) NULL,
                        `zzorsi` VARCHAR(20) NULL,
                        `niin` VARCHAR(12) NOT NULL,
                        `nomen_niin` VARCHAR(255) NULL,
                        `actvy_code` VARCHAR(5) NULL,
                        `zzcog` VARCHAR(5) NULL,
                        `zzlrcstock` VARCHAR(10) NULL,
                        `zzsmic` VARCHAR(5) NULL,
                        `fsc` VARCHAR(5) NULL,
                        `smr1` VARCHAR(2) NULL,
                        `smr2` VARCHAR(2) NULL,
                        `zzmaintcd` VARCHAR(2) NULL,
                        `zzrepairco` VARCHAR(2) NULL,
                        `smr5` VARCHAR(2) NULL,
                        `qty` INT(11) NOT NULL,
                        `meins` VARCHAR(5) NULL,
                        `zzstd` DECIMAL(12,2) NULL,
                        `apl_ael_inde` VARCHAR(50) NULL,
                        `cosal` VARCHAR(5) NULL,
                        `log_sup_stat` VARCHAR(5) NULL,
                        `tech_cog_code` VARCHAR(5) NULL,
                        `sec_classn_code` VARCHAR(5) NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'Procurement Tracker_updated' => [
                'table_name' => 'procurements',
                'sheet_name' => 'PROCUREMENT LIST',
                'updatefield' => 'Procurement',
                
                'headers' => [
                    'FOLDER#',
                    'Program',
                    'REQUEST DATE',
                    'NIIN',
                    'PART #',
                    'MANUFACTURER',
                    'NOMEN',
                    'Purchase Type',
                    'QTY REQUESTED',
                    'REQUESTED BY',
                    'STATUS',
                    'PURCHASE VEHICLE',
                    'ITEM COST (EACH)',
                    'EXTENDED COST',
                    'QUOTE REQUEST DATE',
                    'DATE SUBMITTED',
                    'CONTRACT #',
                    'CLIN #',
                    'QUOTE #',
                    'PO #',
                    'QTY ORDERED',
                    'AWARD DATE',
                    'EDD DATE',
                    'RECEIVE DATE',
                    'COMMENTS'
                ],
                
                'db_columns' => [
                    'folder',
                    'program',
                    'request_date',
                    'niin',
                    'part',
                    'manufacturer',
                    'nomen',
                    'purchase_type',
                    'qty_requested',
                    'requested_by',
                    'status',
                    'purchase_vehicle',
                    'item_cost',
                    'extended_cost',
                    'quote_request_date',
                    'date_submitted',
                    'contract_num',
                    'clin_num',
                    'quote_num',
                    'po_num',
                    'qty_ordered',
                    'award_date',
                    'edd_date',
                    'receive_date',
                    'comments'
                ],
                
                'required_columns' => [
                    'program',
                    'request_date',
                    'niin',
                    'part',
                    'nomen',
                    'purchase_type',
                    'qty_requested',
                    'requested_by',
                    'status'
                ],
                
                'column_types' => [
                    'folder'    => 'string',
                    'program'   => 'string',
                    'request_date'   => 'date',
                    'niin'   => 'string',
                    'part'   => 'string',
                    'manufacturer'  =>  'string',
                    'nomen'   => 'string',
                    'purchase_type' => 'string',
                    'qty_requested'   => 'int',
                    'requested_by'   => 'string',
                    'status'   => 'string',
                    'purchase_vehicle'   => 'string',
                    'item_cost'   => 'decimal',
                    'extended_cost'   => 'decimal',
                    'quote_request_date'   => 'date',
                    'date_submitted'   => 'date',
                    'contract_num'   => 'string',
                    'clin_num'  =>  'string',
                    'quote_num'   => 'string',
                    'po_num'   => 'string',
                    'qty_ordered'   => 'int',
                    'award_date'   => 'date',
                    'edd_date'   => 'string',
                    'receive_date'   => 'string',
                    'comments'   => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `procurements` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `folder` VARCHAR(50) NULL,
                        `program` VARCHAR(12) NOT NULL,
                        `request_date` DATE NOT NULL,
                        `niin` VARCHAR(12) NOT NULL,
                        `part` VARCHAR(100) NOT NULL,
                        `manufacturer` VARCHAR(255) NULL,
                        `nomen` VARCHAR(255) NOT NULL,
                        `purchase_type` VARCHAR(50) NOT NULL,
                        `qty_requested` INT(11) NOT NULL,
                        `requested_by` VARCHAR(100) NOT NULL,
                        `status` VARCHAR(50) NULL,
                        `purchase_vehicle` VARCHAR(100) NULL,
                        `item_cost` DECIMAL(12,2) NULL,
                        `extended_cost` DECIMAL(12,2) NULL,
                        `quote_request_date` DATE NULL,
                        `date_submitted` DATE NULL,
                        `contract_num` VARCHAR(100) NULL,
                        `clin_num` VARCHAR(100) NULL,
                        `quote_num` VARCHAR(100) NULL,
                        `po_num` VARCHAR(100) NULL,
                        `qty_ordered` INT(11) NULL,
                        `award_date` DATE NULL,
                        `edd_date` TEXT NULL,
                        `receive_date` TEXT NULL,
                        `comments` TEXT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'Receipts' => [
                'table_name' => 'receipts',
                'sheet_name' => 'Report',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'SIMINVADJ_TRANSACTIONDATE',
                    'PRIMARYPARTNO',
                    'DESCRIPTION',
                    'NIIN',
                    'SIMINVADJ_ADDQTY',
                    'SIMINVADJ_SUBGROUPTYPE',
                    'SIMINVADJ_MATERIALCODE'
                ],
                
                'db_columns' => [
                    'transactiondate',
                    'primarypartno',
                    'description',
                    'niin',
                    'qty',
                    'subgrouptype',
                    'materialcode'
                ],
                
                'required_columns' => [
                    'transactiondate',
                    'primarypartno',
                    'qty',
                    'subgrouptype',
                    'materialcode'
                ],
                
                'column_types' => [
                    'transactiondate'   => 'date',
                    'primarypartno' => 'string',
                    'description'   => 'string',
                    'niin'       => 'string',
                    'qty'    => 'int',
                    'subgrouptype'   => 'string',
                    'materialcode'       => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `receipts` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `transactiondate` DATE NOT NULL,
                        `primarypartno` VARCHAR(100) NULL,
                        `description` VARCHAR(255) NULL,
                        `niin` VARCHAR(12) NULL,
                        `qty` INT(11) NOT NULL,
                        `subgrouptype` VARCHAR(50) NOT NULL,
                        `materialcode` VARCHAR(2) NOT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'Repairs' => [
                'table_name' => 'repairs',
                'sheet_name' => 'Report',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'TRANSACTIONDATE',
                    'WONO',
                    'PARTNOTOBUILD',
                    'NIIN',
                    'UNITPRICE',
                    'SERIALNO',
                    'SUBGROUPTYPE',
                    'MATERIALCODE',
                    'HOURS',
                    'TECHNICALPOCNAME',
                    'PROBLEM',
                    'CORRECTIVEACTION'
                ],
                
                'db_columns' => [
                    'transactiondate',
                    'wono',
                    'partnotobuild',
                    'niin',
                    'unitprice',
                    'serialno',
                    'subgrouptype',
                    'materialcode',
                    'hours',
                    'technicalpocname',
                    'problem',
                    'correctiveaction'
                ],
                
                'required_columns' => [
                    'transactiondate',
                    'wono',
                    'partnotobuild',
                    'serialno',
                    'subgrouptype',
                    'materialcode'
                ],
                
                'column_types' => [
                    'transactiondate'   => 'date',
                    'wono'  => 'string',
                    'partnotobuild'  => 'string',
                    'niin'  => 'string',
                    'unitprice'  => 'decimal',
                    'serialno'  => 'string',
                    'subgrouptype'  => 'string',
                    'materialcode'  => 'string',
                    'hours'  => 'decimal',
                    'technicalpocname'  => 'string',
                    'problem'  => 'string',
                    'correctiveaction'  => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `repairs` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `transactiondate` DATE NOT NULL,
                        `wono` VARCHAR(50) NOT NULL,
                        `partnotobuild` VARCHAR(100) NOT NULL,
                        `niin` VARCHAR(12) NULL,
                        `unitprice` DECIMAL(12,2) NULL,
                        `serialno` VARCHAR(100) NOT NULL,
                        `subgrouptype` VARCHAR(50) NOT NULL,
                        `materialcode` VARCHAR(2) NOT NULL,
                        `hours` DECIMAL(12,2) NULL,
                        `technicalpocname` VARCHAR(100) NULL,
                        `problem` TEXT NULL,
                        `correctiveaction` TEXT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],
            
            'Shipments' => [
                'table_name' => 'shipments',
                'sheet_name' => 'Report',
                'updatefield' => 'CMPro',
                
                'headers' => [
                    'SIMINVADJ_TRANSACTIONDATE',
                    'PRIMARYPARTNO',
                    'DESCRIPTION',
                    'NIIN',
                    'SIMINVADJ_SUBQTY',
                    'SIMINVADJ_SUBGROUPTYPE',
                    'SIMINVADJ_MATERIALCODE',
                    'SIMINVADJ_ISSUELOCATION',
                    'SIMINVADJ_DOCNO'
                ],
                
                'db_columns' => [
                    'transactiondate',
                    'primarypartno',
                    'description',
                    'niin',
                    'qty',
                    'subgrouptype',
                    'materialcode',
                    'issuelocation',
                    'docno'
                ],
                
                'required_columns' => [
                    'transactiondate',
                    'primarypartno',
                    'qty',
                    'subgrouptype',
                    'materialcode',
                    'issuelocation',
                    'docno'
                ],
                
                'column_types' => [
                    'transactiondate'   => 'date',
                    'primarypartno' => 'string',
                    'description'   => 'string',
                    'niin'       => 'string',
                    'qty'    => 'int',
                    'subgrouptype'   => 'string',
                    'materialcode'       => 'string',
                    'issuelocation'      => 'string',
                    'docno'     => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `shipments` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `transactiondate` DATE NOT NULL,
                        `primarypartno` VARCHAR(100) NULL,
                        `description` VARCHAR(255) NULL,
                        `niin` VARCHAR(12) NULL,
                        `qty` INT(11) NOT NULL,
                        `subgrouptype` VARCHAR(50) NOT NULL,
                        `materialcode` VARCHAR(2) NOT NULL,
                        `issuelocation` VARCHAR(50) NOT NULL,
                        `docno` VARCHAR(50) NOT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ],

            'SHIPMENT TRACKING INFORMATION2' => [
                'table_name' => 'shipment_tracking',
                'sheet_name' => 'Sheet1',
                'updatefield' => 'CAVS',
                
                'headers' => [
                    'DATE',
                    'DOCUMENT #',
                    'COMMAND',
                    'MODE',
                    'SHIPPING PRIORITY',
                    'TCN #',
                    'TMR #',
                    'DIMS',
                    'WEIGHT',
                    'COST',
                    'RCDN',
                    'CAV DATE',
                    'GTO CUSTODY',
                    'SHIP DATE',
                    'FINAL SHIP MODE',
                    'TRACKING #',
                    'DELIVERY DATE',
                    'SIGNATURE',
                    'NOTES'
                ],
                
                'db_columns' => [
                    'date',
                    'documentnumber',
                    'command',
                    'mode',
                    'shippingpriority',
                    'tcnnumber',
                    'tmrnumber',
                    'dims',
                    'weight',
                    'cost',
                    'rcdn',
                    'cavdate',
                    'gtocustody',
                    'shipdate',
                    'finalshipmode',
                    'trackingnumber',
                    'deliverydate',
                    'signature',
                    'notes'
                ],
                
                'required_columns' => [
                    'date',
                    'documentnumber',
                    'command',
                    'mode',
                    'shippingpriority',
                    'tcnnumber',
                    'tmrnumber'
                ],
                
                'column_types' => [
                    'date'    => 'date',
                    'documentnumber'    => 'string',
                    'command'    => 'string',
                    'mode'    => 'string',
                    'shippingpriority'    => 'string',
                    'tcnnumber'    => 'string',
                    'tmrnumber'    => 'string',
                    'dims'    => 'string',
                    'weight'    => 'string',
                    'cost'    => 'decimal',
                    'rcdn'    => 'string',
                    'cavdate'    => 'string',
                    'gtocustody'    => 'string',
                    'shipdate'    => 'string',
                    'finalshipmode'    => 'string',
                    'trackingnumber'    => 'string',
                    'deliverydate'    => 'string',
                    'signature'    => 'string',
                    'notes'    => 'string'
                ],
                
                'create_sql' => "
                    CREATE TABLE `shipment_tracking` (
                        `id` INT NOT NULL AUTO_INCREMENT,
                        `date` DATE NOT NULL,
                        `documentnumber` VARCHAR(100) NOT NULL,
                        `command` VARCHAR(150) NOT NULL,
                        `mode` VARCHAR(50) NOT NULL,
                        `shippingpriority` VARCHAR(50) NOT NULL,
                        `tcnnumber` VARCHAR(50) NOT NULL,
                        `tmrnumber` VARCHAR(50) NOT NULL,
                        `dims` VARCHAR(50) NULL,
                        `weight` VARCHAR(50) NULL,
                        `cost` DECIMAL (12,2) NULL,
                        `rcdn` VARCHAR(50) NULL,
                        `cavdate` VARCHAR(50) NULL,
                        `gtocustody` VARCHAR(50) NULL,
                        `shipdate` VARCHAR(50) NULL,
                        `finalshipmode` VARCHAR(150) NULL,
                        `trackingnumber` VARCHAR(150) NULL,
                        `deliverydate` VARCHAR(50) NULL,
                        `signature` VARCHAR(150) NULL,
                        `notes` TEXT NULL,
                        PRIMARY KEY (`id`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                "
            ]
            
        ];
        
        return $formats[$excelKey] ?? null;
    }
}

?>
