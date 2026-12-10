<?php
include_once APP_ROOT . '/bin/Utilities/db.php';

class MinMax
{
    public function getMinMaxData(string $selectedProgram): array
    {
        $db = new db();
        
        $sql = "
            WITH ranked_edl AS (
                SELECT
                    l.niin,
                    l.nomen,
                    l.zzcog,
                    l.iras_value,
                    ROW_NUMBER() OVER (
                        PARTITION BY l.niin
                        ORDER BY l.iras_value DESC
                    ) AS rn
                FROM lms21_edl_el1 l
                INNER JOIN SYS_program_mapping pm
                    ON l.zzlrcstock = pm.source_program
                WHERE pm.normalized_program = ?
            )
            SELECT
                l.niin AS `NIIN`,
                l.nomen AS `NOMEN`,
                l.zzcog AS `COG`,
                l.iras_value AS `CAV_QTRDEMAND`,
                COALESCE(i.`A OnHand`, 0) AS `A OnHand`,
                COALESCE(i.`D OnHand`, 0) AS `D OnHand`,
                COALESCE(i.`G OnHand`, 0) AS `G OnHand`,
                COALESCE(i.`F OnHand`, 0) AS `F OnHand`
            FROM ranked_edl l
            LEFT JOIN
                (
                    SELECT
                        inventory.niin AS NIIN,
                        SUM(CASE
                            WHEN inventory.materialcode = 'A'
                            THEN inventory.onhandqty
                            ELSE 0
                        END) AS `A OnHand`,
                        SUM(CASE
                            WHEN inventory.materialcode = 'D'
                            THEN inventory.onhandqty
                            ELSE 0
                        END) AS `D OnHand`,
                        SUM(CASE
                            WHEN inventory.materialcode = 'G'
                            THEN inventory.onhandqty
                            ELSE 0
                        END) AS `G OnHand`,
                        SUM(CASE
                            WHEN inventory.materialcode = 'F'
                                AND inventory.purposecode <> 'Z'
                            THEN inventory.onhandqty
                            ELSE 0
                        END) AS `F OnHand`
                    FROM inventory
                    GROUP BY inventory.niin
                ) i
                    ON l.niin = i.NIIN
            WHERE l.rn = 1
            ORDER BY l.iras_value DESC, l.niin;
        ";
        
        $row = $db->query($sql, $selectedProgram)->fetchArray();
        
        $db->close();
        
        return $row;
    }
}