<?php
include_once APP_ROOT . '/bin/Utilities/db.php';

class MinMax
{
    /* ===================================================================
     * CONFIGURABLE INVENTORY PLANNING PARAMETERS
     *
     * Adjust these to change inventory planning policy without modifying
     * SQL queries or calculation logic.
     * =================================================================== */
    
    /**
     * Minimum quarterly demand coverage multiplier.
     *
     * Controls how many quarters of planning demand the minimum stock
     * level represents.
     * Minimum = MAX(MIN_STOCK_FLOOR, CEIL(Planning_Qtr_Demand * MIN_DEMAND_MULTIPLIER)).
     *
     * Effect of change:
     *   0.5 -> half-quarter coverage (aggressive, less safety stock)
     *   1.0 -> one quarter coverage (default)
     *   1.5 -> 1.5 quarters (more conservative)
     *   2.0 -> two quarters (same as max default)
     *
     * Must be > 0. The MIN_STOCK_FLOOR always applies.
     */
    const MIN_DEMAND_MULTIPLIER = 1.0;
    
    /**
     * Maximum quarterly demand coverage multiplier.
     *
     * Controls how many quarters of planning demand the maximum stock
     * level represents.
     * Maximum = MAX(MIN_STOCK_FLOOR, CEIL(Planning_Qtr_Demand * MAX_DEMAND_MULTIPLIER)),
     * always at least Recommended_Minimum + 1.
     *
     * Effect of change:
     *   1.5 -> 1.5 quarters coverage
     *   2.0 -> two quarters coverage (default)
     *   2.5 -> 2.5 quarters (more conservative)
     *   3.0 -> three quarters
     *
     * Must be >= MIN_DEMAND_MULTIPLIER. Result is always >= MIN_STOCK_FLOOR
     * and >= MIN + 1.
     */
    const MAX_DEMAND_MULTIPLIER = 2.0;
    
    /**
     * Universal minimum stock floor.
     *
     * Every supported NIIN has a recommended minimum of at least this
     * many A-condition assets, regardless of demand or COG.
     *
     * Must be >= 1. Changing this does not affect the max formula;
     * the max is always at least floor + 1.
     */
    const MIN_STOCK_FLOOR = 1;
    
    /* ===================================================================
     * THRESHOLDS AND CONSTANTS
     * =================================================================== */
    
    const CONFIDENCE_HIGH = 20;
    const CONFIDENCE_MEDIUM = 10;
    const CONFIDENCE_LOW = 1;
    const RATE_DETERIORATION_THRESHOLD = 20;
    const EXCESS_INVENTORY_FACTOR = 1.5;
    
    /**
     * Repair rate below which the planning rate is considered unreliable
     * and the NIIN is flagged for repair capability evaluation rather
     * than a direct repair-and-purchase recommendation.
     * Expressed as a fraction (0.50 = 50%).
     */
    const LOW_REPAIR_RATE_THRESHOLD = 0.50;
    
    /* ===================================================================
     * MAIN ENTRY POINT
     * =================================================================== */
    
    public function getMinMaxData(string $selectedProgram): array
    {
        $db = new db();
        
        $sql = $this->buildQuery();
        $rows = $db->query($sql, $selectedProgram)->fetchAll();
        
        $db->close();
        
        $results = [];
        foreach ($rows as $row) {
            $results[] = $this->calculateRow($row);
        }
        
        return $results;
    }
    
    /* ===================================================================
     * ROW CALCULATION
     * =================================================================== */
    
    private function calculateRow(array $row): array
    {
        $result = [];
        
        /* Preserve existing output columns */
        $result['NIIN'] = $row['NIIN'];
        $result['NOMEN'] = $row['NOMEN'];
        $result['COG'] = $row['COG'];
        $result['CAV_QTRDEMAND'] = $row['CAV_QTRDEMAND'];
        $result['A OnHand'] = (int)$row['A OnHand'];
        $result['D OnHand'] = (int)$row['D OnHand'];
        $result['G OnHand'] = (int)$row['G OnHand'];
        $result['F OnHand'] = (int)$row['F OnHand'];
        
        /* Demand metrics */
        $result['Demand_3mo'] = (int)$row['Demand_3mo'];
        $result['Demand_6mo'] = (int)$row['Demand_6mo'];
        $result['Demand_12mo'] = (int)$row['Demand_12mo'];
        $result['Demand_24mo'] = (int)$row['Demand_24mo'];
        $result['Outstanding_Backorders'] = (int)$row['Outstanding_Backorders'];
        $result['Last_Shipment_Date'] = $row['Last_Shipment_Date'];
        $result['Shipment_Records'] = (int)$row['Shipment_Records'];
        $result['Avg_Monthly_Demand_12mo'] = $this->calcAvgMonthly($row['Demand_12mo']);
        $result['Avg_Quarterly_Demand_12mo'] = $this->calcAvgQuarterly($row['Demand_12mo']);
        
        /* Planning demand: MAX of CAV quarterly and actual 12-month quarterly */
        $cavQtr = (float)($row['CAV_QTRDEMAND'] ?? 0);
        $actualQtr = $this->calcAvgQuarterly($row['Demand_12mo']);
        $planningQtr = max($cavQtr, $actualQtr);
        $result['Planning_Quarterly_Demand'] = $planningQtr;
        $result['Planning_Monthly_Demand'] = $planningQtr / 3.0;
        
        /* Min/Max stock levels */
        $min = $this->calcMinimum($planningQtr);
        $max = $this->calcMaximum($planningQtr, $min);
        $result['Recommended_Minimum'] = $min;
        $result['Recommended_Maximum'] = $max;
        
        /* Repair statistics - lifetime */
        $ltEligible = (int)$row['Repair_Attempts_Lifetime'];
        $ltTech = (int)$row['Repair_Tech_Successes_Lifetime'];
        $ltRts = (int)$row['Repair_RTS_Successes_Lifetime'];
        $ltPending = (int)$row['Repair_Pending_Parts_Lifetime'];
        $ltFail = (int)$row['Repair_Failures_Lifetime'];
        $result['Repair_Attempts_Lifetime'] = $ltEligible;
        $result['Repair_Tech_Successes_Lifetime'] = $ltTech;
        $result['Repair_RTS_Successes_Lifetime'] = $ltRts;
        $result['Repair_Pending_Parts_Lifetime'] = $ltPending;
        $result['Repair_Failures_Lifetime'] = $ltFail;
        $result['Repair_Tech_Rate_Lifetime'] = $this->calcRate($ltTech, $ltEligible);
        $result['Repair_RTS_Rate_Lifetime'] = $this->calcRate($ltRts, $ltEligible);
        $result['Avg_Labor_Hours_Success'] = $row['Avg_Labor_Hours_Success'];
        $result['Avg_Labor_Hours_Fail'] = $row['Avg_Labor_Hours_Fail'];
        $result['Last_Repair_Date'] = $row['Last_Repair_Date'];
        $result['Last_Successful_Repair_Date'] = $row['Last_Successful_Repair_Date'];
        $result['Distinct_Assets_Repaired'] = (int)$row['Distinct_Assets_Repaired'];
        $result['Total_Repair_Records'] = (int)$row['Total_Repair_Records'];
        
        /* Repair statistics - 12 month */
        $mo12Eligible = (int)$row['Repair_Attempts_12mo'];
        $mo12Tech = (int)$row['Repair_Tech_Successes_12mo'];
        $mo12Rts = (int)$row['Repair_RTS_Successes_12mo'];
        $result['Repair_Attempts_12mo'] = $mo12Eligible;
        $result['Repair_Tech_Successes_12mo'] = $mo12Tech;
        $result['Repair_RTS_Successes_12mo'] = $mo12Rts;
        $result['Repair_Tech_Rate_12mo'] = $this->calcRate($mo12Tech, $mo12Eligible);
        $result['Repair_RTS_Rate_12mo'] = $this->calcRate($mo12Rts, $mo12Eligible);
        
        /* Repair statistics - 24 month */
        $mo24Eligible = (int)$row['Repair_Attempts_24mo'];
        $mo24Tech = (int)$row['Repair_Tech_Successes_24mo'];
        $mo24Rts = (int)$row['Repair_RTS_Successes_24mo'];
        $result['Repair_Attempts_24mo'] = $mo24Eligible;
        $result['Repair_Tech_Successes_24mo'] = $mo24Tech;
        $result['Repair_RTS_Successes_24mo'] = $mo24Rts;
        $result['Repair_Tech_Rate_24mo'] = $this->calcRate($mo24Tech, $mo24Eligible);
        $result['Repair_RTS_Rate_24mo'] = $this->calcRate($mo24Rts, $mo24Eligible);
        
        /* Compute RTS rates for planning rate selection and deterioration check */
        $ltRtsRate = $this->calcRate($ltRts, $ltEligible);
        $mo12RtsRate = $this->calcRate($mo12Rts, $mo12Eligible);
        $mo24RtsRate = $this->calcRate($mo24Rts, $mo24Eligible);
        
        /* Planning rate selection */
        $planningRate = $this->selectPlanningRate($mo12Eligible, $mo24Eligible, $ltEligible, $mo12RtsRate, $mo24RtsRate, $ltRtsRate);
        $result['Planning_Repair_Rate'] = $planningRate;
        $result['Repair_Confidence_Flag'] = $this->determineConfidence($mo12Eligible, $ltEligible);
        $confidenceFlag = $result['Repair_Confidence_Flag'];
        
        /* Rate deterioration flag */
        $deterioration = $this->checkDeterioration($mo12RtsRate, $ltRtsRate, $mo12Eligible, $ltEligible);
        $result['Rate_Deterioration'] = $deterioration;
        
        /* Recovery calculation */
        $aOnHand = (int)$row['A OnHand'];
        $fOnHand = (int)$row['F OnHand'];
        $cog = $row['COG'] ?? '';
        $isRepairable = (str_starts_with($cog, '7'));
        $isConsumable = (str_starts_with($cog, '1'));
        
        $estimatedRecovery = 0;
        if ($isRepairable && $fOnHand > 0 && $planningRate !== null) {
            $expectedRecovery = $fOnHand * $planningRate;
            $estimatedRecovery = (int)floor($expectedRecovery);
            if ($estimatedRecovery > $fOnHand) {
                $estimatedRecovery = $fOnHand;
            }
        }
        $result['Estimated_Recovery'] = $estimatedRecovery;
        $result['Projected_A_Inventory'] = $aOnHand + $estimatedRecovery;
        
        /* Shortage calculations */
        $projectedA = $result['Projected_A_Inventory'];
        $result['Current_Minimum_Shortage'] = max(0, $min - $aOnHand);
        $result['Current_Maximum_Shortage'] = max(0, $max - $aOnHand);
        $result['Projected_Minimum_Shortage'] = max(0, $min - $projectedA);
        
        /* Purchase recommendations */
        $purchaseMin = max(0, $min - $projectedA);
        $purchaseExceed = max(0, $min + 1 - $projectedA);
        $purchaseMax = max(0, $max - $projectedA);
        $result['Purchase_To_Reach_Minimum'] = $purchaseMin;
        $result['Purchase_To_Exceed_Minimum'] = $purchaseExceed;
        $result['Purchase_To_Reach_Maximum'] = $purchaseMax;
        
        /* Recommended action and purchase quantity */
        $backorders = (int)$row['Outstanding_Backorders'];
        $hasInventory = (int)$row['Has_Inventory'];
        $demand24 = (int)$row['Demand_24mo'];
        
        $actionResult = $this->determineAction(
            $cog, $aOnHand, $fOnHand, $min, $max, $projectedA,
            $planningRate, $mo12Eligible, $ltEligible, $backorders,
            $hasInventory, $demand24, $cavQtr, $estimatedRecovery,
            $purchaseExceed, $confidenceFlag
            );
        $result['Recommended_Action'] = $actionResult['action'];
        $result['Recommendation_Reason'] = $actionResult['reason'];
        $result['Data_Limitations'] = $actionResult['limitations'];
        
        $result['Recommended_Purchase_Quantity'] = $actionResult['purchaseQty'];
        
        return $result;
    }
    
    /* ===================================================================
     * CALCULATION HELPERS
     * =================================================================== */
    
    private function calcAvgMonthly($demand12mo): float
    {
        return ((int)$demand12mo) / 12.0;
    }
    
    private function calcAvgQuarterly($demand12mo): float
    {
        return ((int)$demand12mo) / 4.0;
    }
    
    private function calcMinimum(float $planningQtr): int
    {
        $base = (int)ceil($planningQtr * self::MIN_DEMAND_MULTIPLIER);
        return max(self::MIN_STOCK_FLOOR, $base);
    }
    
    private function calcMaximum(float $planningQtr, int $min): int
    {
        $base = (int)ceil($planningQtr * self::MAX_DEMAND_MULTIPLIER);
        $base = max(self::MIN_STOCK_FLOOR, $base);
        return max($min + 1, $base);
    }
    
    private function calcRate(int $successes, int $eligible): ?float
    {
        if ($eligible <= 0) {
            return null;
        }
        return $successes / $eligible;
    }
    
    private function selectPlanningRate(
        int $mo12Eligible, int $mo24Eligible, int $ltEligible,
        ?float $mo12Rts, ?float $mo24Rts, ?float $ltRts
        ): ?float {
            /*
             * Planning rate selection order per approved methodology:
             * 1. 12-month if >= 10 eligible attempts
             * 2. 24-month if >= 10 eligible attempts
             * 3. Lifetime if >= 10 eligible attempts
             * 4. Lifetime with limited-sample warning if 1-9 attempts
             * 5. NULL if no eligible attempts
             */
            if ($mo12Eligible >= self::CONFIDENCE_MEDIUM) {
                return $mo12Rts;
            }
            if ($mo24Eligible >= self::CONFIDENCE_MEDIUM) {
                return $mo24Rts;
            }
            if ($ltEligible >= self::CONFIDENCE_MEDIUM) {
                return $ltRts;
            }
            if ($ltEligible >= self::CONFIDENCE_LOW) {
                return $ltRts;
            }
            return null;
    }
    
    private function determineConfidence(int $mo12Eligible, int $ltEligible): string
    {
        if ($ltEligible >= self::CONFIDENCE_HIGH) {
            return 'High';
        }
        if ($ltEligible >= self::CONFIDENCE_MEDIUM) {
            return 'Medium';
        }
        if ($ltEligible >= self::CONFIDENCE_LOW) {
            return 'Low';
        }
        return 'None';
    }
    
    private function checkDeterioration(?float $mo12Rts, ?float $ltRts, int $mo12Eligible, int $ltEligible): bool
    {
        if ($mo12Eligible < 1 || $ltEligible < 1) {
            return false;
        }
        return ($ltRts - $mo12Rts) * 100 >= self::RATE_DETERIORATION_THRESHOLD;
    }
    
    private function determineAction(
        string $cog, int $aOnHand, int $fOnHand, int $min, int $max,
        int $projectedA, ?float $planningRate, int $mo12Eligible,
        int $ltEligible, int $backorders, int $hasInventory,
        int $demand24, float $cavQtr, int $estimatedRecovery,
        int $purchaseExceed, string $confidenceFlag
        ): array {
            $action = '';
            $reason = '';
            $limitations = [];
            $purchaseQty = 0;
            
            $isRepairable = (str_starts_with($cog, '7'));
            $isConsumable = (str_starts_with($cog, '1'));
            $isUnknownCog = (!$isRepairable && !$isConsumable);
            
            /* Priority 1: Insufficient Data */
            if ($isUnknownCog) {
                $action = 'Insufficient Data';
                $reason = 'COG is unknown (not 7% or 1%). Manual review required.';
                $limitations[] = 'Unknown COG';
                return compact('action', 'reason', 'limitations', 'purchaseQty');
            }
            
            if (!$isRepairable && $hasInventory == 0 && $demand24 == 0 && $cavQtr <= 0 && $ltEligible == 0) {
                $action = 'Insufficient Data';
                $reason = 'No inventory, no demand history, no repair history, and zero CAV demand.';
                $limitations[] = 'No data available';
                return compact('action', 'reason', 'limitations', 'purchaseQty');
            }
            
            /* Priority 2: Review Excess Inventory */
            if ($aOnHand > $max * self::EXCESS_INVENTORY_FACTOR) {
                $action = 'Review Excess Inventory';
                $reason = "A={$aOnHand} exceeds maximum={$max} by more than " . self::EXCESS_INVENTORY_FACTOR . "x. Possible overstock.";
                $limitations[] = 'Excess inventory';
                return compact('action', 'reason', 'limitations', 'purchaseQty');
            }
            
            /* Determine if replenishment is needed */
            $currentShortage = max(0, $min - $aOnHand);
            $projectedShortage = max(0, $min - $projectedA);
            $needsReplenishment = ($currentShortage > 0 || $projectedShortage > 0 || $backorders > 0);
            
            /* Priority 3-4: Sufficient stock with/without backorders */
            if ($aOnHand >= $min && $projectedShortage <= 0) {
                if ($backorders > 0) {
                    $action = 'Monitor Backorders';
                    $reason = "A={$aOnHand} >= Min={$min}, but {$backorders} outstanding backorders indicate unmet demand.";
                    $limitations[] = 'Outstanding backorders';
                    return compact('action', 'reason', 'limitations', 'purchaseQty');
                }
                $action = 'No Action Required';
                $reason = "A={$aOnHand} >= Min={$min}. Maintain current stock levels.";
                return compact('action', 'reason', 'limitations', 'purchaseQty');
            }
            
            /* Replenishment needed - determine repair vs purchase strategy */
            if ($isRepairable && $fOnHand > 0) {
                /* Priority 5: Repair Only - projected A reaches minimum after repairs, rate known */
                if ($planningRate !== null && $projectedShortage <= 0) {
                    $action = 'Repair Only';
                    $reason = "COG 7 repairable. A={$aOnHand}, Min={$min}, F={$fOnHand}, RTS rate=" . $this->formatPercent($planningRate) . ". Projected recovery of {$estimatedRecovery} brings A to {$projectedA}, meeting the minimum. Evaluate F-condition stock for in-house repair; no purchase required.";
                    return compact('action', 'reason', 'limitations', 'purchaseQty');
                }
                
                /* Priority 6: Evaluate Repair Capability - rate uncertain (NULL, <50%, or small sample) */
                $rateUncertain = ($planningRate === null)
                || ($planningRate < self::LOW_REPAIR_RATE_THRESHOLD)
                || ($confidenceFlag === 'Low');
                
                if ($rateUncertain) {
                    $action = 'Evaluate Repair Capability';
                    if ($planningRate === null) {
                        $reason = "COG 7 with F={$fOnHand} stock but no eligible repair history. Recovery probability unknown. Evaluate capability; purchase recommended as fallback.";
                        $limitations[] = 'No repair history';
                        $limitations[] = 'Unknown success rate';
                    } else {
                        $reason = "COG 7 with F={$fOnHand}, RTS rate=" . $this->formatPercent($planningRate) . " (confidence: {$confidenceFlag}). Rate is low or sample is small. Assess repair capability; purchase recommended as fallback.";
                        $limitations[] = 'Low repair rate or sample size';
                    }
                    $purchaseQty = $purchaseExceed;
                    return compact('action', 'reason', 'limitations', 'purchaseQty');
                }
                
                /* Priority 7: Repair and Purchase - rate reliable, still short after projected repairs */
                $action = 'Repair and Purchase';
                $reason = "COG 7 repairable. A={$aOnHand}, Min={$min}, F={$fOnHand}, RTS rate=" . $this->formatPercent($planningRate) . ". Recover {$estimatedRecovery}, but still " . $projectedShortage . " short of minimum. Purchase " . $purchaseExceed . " to exceed min.";
                $purchaseQty = $purchaseExceed;
                $limitations[] = 'Repair and purchase required';
                return compact('action', 'reason', 'limitations', 'purchaseQty');
            }
            
            /* COG 7 without F stock, or consumable */
            if ($isConsumable || ($isRepairable && $fOnHand == 0)) {
                $action = 'Purchase';
                $target = ($isConsumable) ? 'consumable' : 'repairable without F stock';
                $reason = "{$target}. A={$aOnHand}, Min={$min}. Purchase to exceed minimum.";
                $purchaseQty = $purchaseExceed;
                return compact('action', 'reason', 'limitations', 'purchaseQty');
            }
            
            /* Fallback */
            $action = 'Purchase';
            $reason = "A={$aOnHand}, Min={$min}. Purchase to exceed minimum.";
            $purchaseQty = $purchaseExceed;
            return compact('action', 'reason', 'limitations', 'purchaseQty');
    }
    
    private function formatPercent(float $rate): string
    {
        return number_format($rate * 100, 1) . '%';
    }
    
    /* ===================================================================
     * SQL QUERY BUILDER
     * =================================================================== */
    
    private function buildQuery(): string
    {
        $sql = "
            WITH ranked_edl AS (
                SELECT
                    l.niin,
                    l.nomen,
                    l.zzcog,
                    l.iras_value,
                    ROW_NUMBER() OVER (
                        PARTITION BY l.niin
                        ORDER BY l.iras_value DESC, l.nomen ASC
                    ) AS rn
                FROM lms21_edl_el1 l
                INNER JOIN SYS_program_mapping pm
                    ON l.zzlrcstock = pm.source_program
                WHERE pm.normalized_program = ?
            ),
            inventory_agg AS (
                SELECT
                    inv.niin AS NIIN,
                    SUM(CASE WHEN inv.materialcode = 'A' THEN inv.onhandqty ELSE 0 END) AS a_onhand,
                    SUM(CASE WHEN inv.materialcode = 'D' THEN inv.onhandqty ELSE 0 END) AS d_onhand,
                    SUM(CASE WHEN inv.materialcode = 'G' THEN inv.onhandqty ELSE 0 END) AS g_onhand,
                    SUM(CASE WHEN inv.materialcode = 'F' AND inv.purposecode <> 'Z' THEN inv.onhandqty ELSE 0 END) AS f_onhand,
                    COUNT(*) AS has_inventory
                FROM inventory inv
                GROUP BY inv.niin
            ),
            demand_agg AS (
                SELECT
                    req.niin AS NIIN,
                    SUM(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                             AND req.date_shipped >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
                             AND req.date_shipped <= CURDATE()
                        THEN req.qty ELSE 0 END) AS demand_3mo,
                    SUM(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                             AND req.date_shipped >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                             AND req.date_shipped <= CURDATE()
                        THEN req.qty ELSE 0 END) AS demand_6mo,
                    SUM(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                             AND req.date_shipped >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                             AND req.date_shipped <= CURDATE()
                        THEN req.qty ELSE 0 END) AS demand_12mo,
                    SUM(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                             AND req.date_shipped >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
                             AND req.date_shipped <= CURDATE()
                        THEN req.qty ELSE 0 END) AS demand_24mo,
                    SUM(CASE WHEN req.status = 'BACKORDERED' THEN req.qty ELSE 0 END) AS backorders,
                    MAX(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED') THEN req.date_shipped END) AS last_shipment,
                    COUNT(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED') THEN 1 END) AS shipment_records
                FROM cav_requisitions req
                GROUP BY req.niin
            ),
            repair_lifetime AS (
                SELECT
                    r.niin AS NIIN,
                    COUNT(CASE WHEN r.materialcode IN ('A','D','G','F','H') THEN 1 END) AS eligible_attempts,
                    COUNT(CASE WHEN r.materialcode IN ('A','D','G') THEN 1 END) AS tech_successes,
                    COUNT(CASE WHEN r.materialcode = 'A' THEN 1 END) AS rts_successes,
                    COUNT(CASE WHEN r.materialcode IN ('D','G') THEN 1 END) AS pending_parts,
                    COUNT(CASE WHEN r.materialcode IN ('F','H') THEN 1 END) AS failures,
                    AVG(CASE WHEN r.materialcode IN ('A','D','G') THEN r.hours END) AS avg_hours_success,
                    AVG(CASE WHEN r.materialcode IN ('F','H') THEN r.hours END) AS avg_hours_fail,
                    MAX(r.transactiondate) AS last_repair,
                    MAX(CASE WHEN r.materialcode IN ('A','D','G') THEN r.transactiondate END) AS last_success,
                    COUNT(DISTINCT CASE WHEN r.serialno IS NOT NULL AND r.serialno <> '0000' THEN r.serialno END) AS distinct_assets,
                    COUNT(*) AS total_records
                FROM repairs r
                WHERE r.niin IS NOT NULL AND r.niin <> ''
                GROUP BY r.niin
            ),
            repair_12mo AS (
                SELECT
                    r.niin AS NIIN,
                    COUNT(CASE WHEN r.materialcode IN ('A','D','G','F','H') THEN 1 END) AS eligible_attempts_12mo,
                    COUNT(CASE WHEN r.materialcode IN ('A','D','G') THEN 1 END) AS tech_successes_12mo,
                    COUNT(CASE WHEN r.materialcode = 'A' THEN 1 END) AS rts_successes_12mo
                FROM repairs r
                WHERE r.niin IS NOT NULL AND r.niin <> ''
                  AND r.transactiondate >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                  AND r.transactiondate <= CURDATE()
                GROUP BY r.niin
            ),
            repair_24mo AS (
                SELECT
                    r.niin AS NIIN,
                    COUNT(CASE WHEN r.materialcode IN ('A','D','G','F','H') THEN 1 END) AS eligible_attempts_24mo,
                    COUNT(CASE WHEN r.materialcode IN ('A','D','G') THEN 1 END) AS tech_successes_24mo,
                    COUNT(CASE WHEN r.materialcode = 'A' THEN 1 END) AS rts_successes_24mo
                FROM repairs r
                WHERE r.niin IS NOT NULL AND r.niin <> ''
                  AND r.transactiondate >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
                  AND r.transactiondate <= CURDATE()
                GROUP BY r.niin
            )
            SELECT
                l.niin AS `NIIN`,
                l.nomen AS `NOMEN`,
                l.zzcog AS `COG`,
                l.iras_value AS `CAV_QTRDEMAND`,
                COALESCE(i.a_onhand, 0) AS `A OnHand`,
                COALESCE(i.d_onhand, 0) AS `D OnHand`,
                COALESCE(i.g_onhand, 0) AS `G OnHand`,
                COALESCE(i.f_onhand, 0) AS `F OnHand`,
                COALESCE(d.demand_3mo, 0) AS `Demand_3mo`,
                COALESCE(d.demand_6mo, 0) AS `Demand_6mo`,
                COALESCE(d.demand_12mo, 0) AS `Demand_12mo`,
                COALESCE(d.demand_24mo, 0) AS `Demand_24mo`,
                COALESCE(d.backorders, 0) AS `Outstanding_Backorders`,
                d.last_shipment AS `Last_Shipment_Date`,
                d.shipment_records AS `Shipment_Records`,
                COALESCE(rl.eligible_attempts, 0) AS `Repair_Attempts_Lifetime`,
                COALESCE(rl.tech_successes, 0) AS `Repair_Tech_Successes_Lifetime`,
                COALESCE(rl.rts_successes, 0) AS `Repair_RTS_Successes_Lifetime`,
                COALESCE(rl.pending_parts, 0) AS `Repair_Pending_Parts_Lifetime`,
                COALESCE(rl.failures, 0) AS `Repair_Failures_Lifetime`,
                rl.avg_hours_success AS `Avg_Labor_Hours_Success`,
                rl.avg_hours_fail AS `Avg_Labor_Hours_Fail`,
                rl.last_repair AS `Last_Repair_Date`,
                rl.last_success AS `Last_Successful_Repair_Date`,
                COALESCE(rl.distinct_assets, 0) AS `Distinct_Assets_Repaired`,
                COALESCE(rl.total_records, 0) AS `Total_Repair_Records`,
                COALESCE(r12.eligible_attempts_12mo, 0) AS `Repair_Attempts_12mo`,
                COALESCE(r12.tech_successes_12mo, 0) AS `Repair_Tech_Successes_12mo`,
                COALESCE(r12.rts_successes_12mo, 0) AS `Repair_RTS_Successes_12mo`,
                COALESCE(r24.eligible_attempts_24mo, 0) AS `Repair_Attempts_24mo`,
                COALESCE(r24.tech_successes_24mo, 0) AS `Repair_Tech_Successes_24mo`,
                COALESCE(r24.rts_successes_24mo, 0) AS `Repair_RTS_Successes_24mo`,
                COALESCE(i.has_inventory, 0) AS `Has_Inventory`
            FROM ranked_edl l
            LEFT JOIN inventory_agg i ON l.niin = i.NIIN
            LEFT JOIN demand_agg d ON l.niin = d.NIIN
            LEFT JOIN repair_lifetime rl ON l.niin = rl.NIIN
            LEFT JOIN repair_12mo r12 ON l.niin = r12.NIIN
            LEFT JOIN repair_24mo r24 ON l.niin = r24.NIIN
            WHERE l.rn = 1
            ORDER BY l.iras_value DESC, l.niin;
        ";
        
        return $sql;
    }
}
