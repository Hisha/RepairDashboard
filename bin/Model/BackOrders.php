<?php
include_once APP_ROOT . '/bin/Utilities/db.php';
include_once APP_ROOT . '/bin/Utilities/helpers.php';

class BackOrders
{
    public function getBackOrderList(?string $priority = null): array
    {
        $db = new db();
        
        $locationFilter = helpers::getNorthSouthSql('SYS_program_mapping');
        
        $sql = "
        SELECT
            cav_requisitions.date_recv AS 'Date Received',
            cav_requisitions.program AS 'Program',
            cav_requisitions.priority AS 'Priority',
            cav_requisitions.command AS 'Command',
            cav_requisitions.req_number AS 'Req Number',
            cav_requisitions.niin AS 'NIIN',
            cav_requisitions.nomen AS 'Nomen',
            cav_requisitions.qty AS 'QTY',
            cav_requisitions.notes AS 'Notes'
        FROM cav_requisitions
        INNER JOIN SYS_program_mapping
            ON cav_requisitions.program = SYS_program_mapping.source_program
        WHERE cav_requisitions.status = 'BACKORDERED'
        {$locationFilter['sql']}
    ";
        
        $params = $locationFilter['params'];
        
        if (!empty($priority)) {
            $sql .= " AND cav_requisitions.priority = ?";
            $params[] = $priority;
        }
        
        $sql .= " ORDER BY cav_requisitions.date_recv ASC";
        
        $results = $db->query($sql, ...$params)->fetchAll();
        
        $db->close();
        
        return $results;
    }
    
    public function getBackOrderListByDateRange(string $startDate, string $endDate): array
    {
        $db = new db();
        
        $locationFilter = helpers::getNorthSouthSql('SYS_program_mapping');
        
        $sql = "
        SELECT
            cav_requisitions.date_recv AS 'Date Received',
            cav_requisitions.program AS 'Program',
            cav_requisitions.priority AS 'Priority',
            cav_requisitions.command AS 'Command',
            cav_requisitions.req_number AS 'Req Number',
            cav_requisitions.niin AS 'NIIN',
            cav_requisitions.nomen AS 'Nomen',
            cav_requisitions.qty AS 'QTY',
            cav_requisitions.notes AS 'Notes'
        FROM cav_requisitions
        INNER JOIN SYS_program_mapping
            ON cav_requisitions.program = SYS_program_mapping.source_program
        WHERE cav_requisitions.status = 'BACKORDERED'
            AND cav_requisitions.date_recv Between ? and ?
        {$locationFilter['sql']}
    ";
        
        $params = array_merge([$startDate, $endDate], $locationFilter['params']);
        
        $sql .= " ORDER BY cav_requisitions.date_recv ASC";
        
        $results = $db->query($sql, ...$params)->fetchAll();
        
        $db->close();
        
        return $results;
    }
    
    public function fillBackOrdersPieChart(): array
    {
        $db = new db();
        
        $locationFilter = helpers::getNorthSouthSql('SYS_program_mapping');
        
        $sql = "
        SELECT
            cav_requisitions.priority AS 'Priority',
            COUNT(*) AS 'Qty'
        FROM cav_requisitions
        INNER JOIN SYS_program_mapping
            ON cav_requisitions.program = SYS_program_mapping.source_program
        WHERE cav_requisitions.status = 'BACKORDERED'
        {$locationFilter['sql']}
        GROUP BY cav_requisitions.priority
        ORDER BY cav_requisitions.priority
    ";
        
        $results = $db->query($sql, ...$locationFilter['params'])->fetchAll();
        
        $db->close();
        
        return $results;
    }
    
    /**
     * Distinct backordered NIINs that have matching on-hand quantity in canes_inventory.
     * NIINs with no CANES stock are omitted so the list is only what CANES can possibly fill.
     */
    public function getCanesAvailability(?string $priority = null): array
    {
        $db = new db();
        
        $locationFilter = helpers::getNorthSouthSql('SYS_program_mapping');
        
        $sql = "
        SELECT
            bo.niin AS 'NIIN',
            COALESCE(NULLIF(bo.part_number, ''), ci.part_number) AS 'Part Number',
            COALESCE(NULLIF(bo.nomen, ''), ci.nomen) AS 'Nomen',
            bo.qty_needed AS 'Qty Needed',
            ci.canes_qty AS 'CANES Qty'
        FROM (
            SELECT
                cav_requisitions.niin,
                MAX(cav_requisitions.part_number) AS part_number,
                MAX(cav_requisitions.nomen) AS nomen,
                SUM(cav_requisitions.qty) AS qty_needed
            FROM cav_requisitions
            INNER JOIN SYS_program_mapping
                ON cav_requisitions.program = SYS_program_mapping.source_program
            WHERE cav_requisitions.status = 'BACKORDERED'
                AND cav_requisitions.niin IS NOT NULL
                AND cav_requisitions.niin <> ''
            {$locationFilter['sql']}
    ";
        
        $params = $locationFilter['params'];
        
        if (!empty($priority)) {
            $sql .= " AND cav_requisitions.priority = ?";
            $params[] = $priority;
        }
        
        $sql .= "
            GROUP BY cav_requisitions.niin
        ) bo
        INNER JOIN (
            SELECT
                canes_inventory.niin,
                MAX(canes_inventory.primarypartno) AS part_number,
                MAX(canes_inventory.description) AS nomen,
                SUM(canes_inventory.onhandqty) AS canes_qty
            FROM canes_inventory
            WHERE canes_inventory.onhandqty > 0
                AND canes_inventory.niin IS NOT NULL
                AND canes_inventory.niin <> ''
            GROUP BY canes_inventory.niin
            HAVING SUM(canes_inventory.onhandqty) > 0
        ) ci
            ON bo.niin = ci.niin
        ORDER BY bo.qty_needed DESC, bo.niin ASC
    ";
        
        $results = $db->query($sql, ...$params)->fetchAll();
        
        $db->close();
        
        return $results;
    }
}
