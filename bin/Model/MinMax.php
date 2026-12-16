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

    /**
     * Number of calendar-equivalent quarters of shipped demand used to
     * compute actual quarterly demand (date_shipped, SHIPPED / B/O SHIPPED).
     *
     * Window length in months = SHIP_DEMAND_QUARTERS * 3 (default 15 months).
     * Calculated quarterly demand = shipped qty in that window / SHIP_DEMAND_QUARTERS.
     * Zero-shipment quarters still count in the divisor so a quiet year
     * does not inflate the average.
     *
     * Planning demand = MAX(official CAV quarterly, this 5-quarter average).
     * CAV still wins when it is higher than actual shipments.
     */
    const SHIP_DEMAND_QUARTERS = 5;

    /**
     * Default number of demand drivers shown on the CAV Top 20 and
     * MESC Top 20 views.
     *
     * CAV ranking uses official CAV quarterly demand (iras_value).
     * MESC ranking uses 5-quarter shipping demand (Demand_15mo / 5).
     */
    const TOP_N_DEMAND_DRIVERS = 20;

    /** Rank by official CAV quarterly demand (iras_value). */
    const RANK_CAV = 'cav';

    /** Rank by MESC 5-quarter shipping demand. */
    const RANK_MESC = 'mesc';

    /** No top-N cut; return every supported NIIN. */
    const RANK_ALL = 'all';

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

    /**
     * Earliest date treated as valid for historical windows.
     * Excludes zero-dates, placeholders, and garbage timestamps.
     */
    const MIN_VALID_HISTORY_DATE = '1900-01-01';

    /* ===================================================================
     * MAIN ENTRY POINT
     * =================================================================== */

    /**
     * Load min/max planning rows.
     *
     * NIINs come from lms21_edl_el1 (EL1 / CANES). Program is optional;
     * the procurements tab does not filter by program because NIIN already
     * ties the item to its LMS-21 program.
     *
     * @param string|null   $selectedProgram Normalized program name, or null for all EDL NIINs.
     * @param bool|string   $rankMode        RANK_CAV, RANK_MESC, RANK_ALL.
     *                                       Legacy bool still accepted: true = CAV top N, false = all.
     */
    public function getMinMaxData(?string $selectedProgram = null, $rankMode = self::RANK_CAV): array
    {
        $rankMode = $this->normalizeRankMode($rankMode);

        $db = new db();

        [$sql, $params] = $this->buildQuery($selectedProgram, $rankMode);
        $rows = $db->query($sql, ...$params)->fetchAll();

        $db->close();

        $results = [];
        foreach ($rows as $row) {
            $results[] = $this->calculateRow($row);
        }

        return $results;
    }

    /**
     * Public wrapper so calculation logic can be unit-tested without a database.
     */
    public function calculateRowFromData(array $row): array
    {
        return $this->calculateRow($row);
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
        $result['Demand_15mo'] = (int)($row['Demand_15mo'] ?? 0);
        $result['Demand_24mo'] = (int)$row['Demand_24mo'];
        $result['Outstanding_Backorders'] = (int)$row['Outstanding_Backorders'];
        $result['Last_Shipment_Date'] = $row['Last_Shipment_Date'];
        $result['Shipment_Records'] = (int)($row['Shipment_Records'] ?? 0);
        $result['Avg_Monthly_Demand_12mo'] = $this->calcAvgMonthly($row['Demand_12mo']);
        $result['Avg_Quarterly_Demand_12mo'] = $this->calcAvgQuarterly($row['Demand_12mo']);
        $result['Avg_Quarterly_Demand_5qtr'] = $this->calcAvgQuarterlyWindow(
            $result['Demand_15mo'],
            self::SHIP_DEMAND_QUARTERS
        );

        /* Missing vs confirmed-zero demand (correction 8) */
        $hasDemandHistory = (int)($row['Has_Demand_History'] ?? 0);
        $result['Has_Demand_History'] = $hasDemandHistory;
        $result['Demand_History_Status'] = $this->demandHistoryStatus(
            $hasDemandHistory,
            $result['Shipment_Records'],
            $result['Demand_24mo']
        );

        /* Missing inventory records vs existing zero-qty records (correction 7) */
        $inventoryRowCount = (int)($row['Has_Inventory'] ?? 0);
        $result['Has_Inventory'] = $inventoryRowCount;
        $hasInventoryRecord = $inventoryRowCount > 0 ? 1 : 0;
        $result['Has_Inventory_Record'] = $hasInventoryRecord;
        $usableOnHand = $result['A OnHand'] + $result['D OnHand'] + $result['G OnHand'] + $result['F OnHand'];
        $result['Inventory_Status'] = $this->inventoryStatus($hasInventoryRecord, $usableOnHand);

        /* Planning demand: MAX of official CAV quarterly and actual
         * 5-quarter (15-month) shipped average. Low historical demand
         * must not override positive official CAV demand. */
        $cavQtr = (float)($row['CAV_QTRDEMAND'] ?? 0);
        $actualQtr = $result['Avg_Quarterly_Demand_5qtr'];
        $planningQtr = max($cavQtr, $actualQtr);
        $result['Planning_Quarterly_Demand'] = $planningQtr;
        $result['Planning_Monthly_Demand'] = $planningQtr / 3.0;

        /* Min/Max stock levels — permanent targets; backorders do not change them */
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
        $result['Avg_Labor_Hours_Success'] = $row['Avg_Labor_Hours_Success'] ?? null;
        $result['Avg_Labor_Hours_Fail'] = $row['Avg_Labor_Hours_Fail'] ?? null;
        $result['Last_Repair_Date'] = $row['Last_Repair_Date'] ?? null;
        $result['Last_Successful_Repair_Date'] = $row['Last_Successful_Repair_Date'] ?? null;
        $result['Distinct_Assets_Repaired'] = (int)($row['Distinct_Assets_Repaired'] ?? 0);
        $result['Total_Repair_Records'] = (int)($row['Total_Repair_Records'] ?? 0);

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
        $selected = $this->selectPlanningRate(
            $mo12Eligible, $mo24Eligible, $ltEligible,
            $mo12RtsRate, $mo24RtsRate, $ltRtsRate
        );
        $planningRate = $selected['rate'];
        $result['Planning_Repair_Rate'] = $planningRate;
        $result['Planning_Rate_Window'] = $selected['window'];
        $result['Repair_Confidence_Flag'] = $this->determineConfidence($selected['sample']);
        $confidenceFlag = $result['Repair_Confidence_Flag'];

        /* Rate deterioration flag */
        $deterioration = $this->checkDeterioration($mo12RtsRate, $ltRtsRate, $mo12Eligible, $ltEligible);
        $result['Rate_Deterioration'] = $deterioration ? 'Yes' : 'No';

        /* Recovery calculation — RTS rate applied to F-condition (purpose Z excluded in SQL) */
        $aOnHand = (int)$row['A OnHand'];
        $dOnHand = (int)$row['D OnHand'];
        $gOnHand = (int)$row['G OnHand'];
        $fOnHand = (int)$row['F OnHand'];
        $cog = (string)($row['COG'] ?? '');
        $isRepairable = $this->isRepairableCog($cog);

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

        /* Backorders drain A-condition stock when receipts arrive, but they
         * do not change permanent min/max. Allocation of specific A assets
         * to open BOs cannot be established from current tables, so BO qty
         * is applied once as a future drain (no double count). */
        $backorders = (int)$row['Outstanding_Backorders'];
        $projectedA = $result['Projected_A_Inventory'];
        $netAfterBo = $projectedA - $backorders;
        $result['Net_Position_After_Backorders'] = $netAfterBo;

        /* Shortage calculations (shelf vs min/max; BO handled in purchase qty) */
        $result['Current_Minimum_Shortage'] = max(0, $min - $aOnHand);
        $result['Current_Maximum_Shortage'] = max(0, $max - $aOnHand);
        $result['Projected_Minimum_Shortage'] = max(0, $min - $projectedA);

        /* Purchase recommendations include outstanding backorders as a drain */
        $purchaseMin = max(0, $min - $netAfterBo);
        $purchaseExceed = max(0, ($min + 1) - $netAfterBo);
        $purchaseMax = max(0, $max - $netAfterBo);
        $result['Purchase_To_Reach_Minimum'] = $purchaseMin;
        $result['Purchase_To_Exceed_Minimum'] = $purchaseExceed;
        $result['Purchase_To_Reach_Maximum'] = $purchaseMax;

        $dgReview = ($dOnHand > 0 || $gOnHand > 0);
        $result['DG_Review_Recommended'] = $dgReview ? 'Yes' : 'No';

        $demand24 = (int)$row['Demand_24mo'];

        $actionResult = $this->determineAction(
            $cog,
            $aOnHand,
            $dOnHand,
            $gOnHand,
            $fOnHand,
            $min,
            $max,
            $projectedA,
            $netAfterBo,
            $planningRate,
            $selected['window'],
            $confidenceFlag,
            $backorders,
            $hasInventoryRecord,
            $hasDemandHistory,
            $demand24,
            $cavQtr,
            $ltEligible,
            $estimatedRecovery,
            $purchaseExceed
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

    private function isRepairableCog(string $cog): bool
    {
        return str_starts_with($cog, '7');
    }

    private function isConsumableCog(string $cog): bool
    {
        return str_starts_with($cog, '1');
    }

    private function calcAvgMonthly($demand12mo): float
    {
        return ((int)$demand12mo) / 12.0;
    }

    private function calcAvgQuarterly($demand12mo): float
    {
        return ((int)$demand12mo) / 4.0;
    }

    /**
     * Average shipped qty per quarter over a fixed window.
     * Always divides by the full window so empty quarters pull the average down.
     */
    private function calcAvgQuarterlyWindow($demandQty, int $quarters): float
    {
        if ($quarters <= 0) {
            return 0.0;
        }
        return ((int)$demandQty) / (float)$quarters;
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

    /**
     * Planning rate selection order per approved methodology:
     * 1. 12-month if >= 10 eligible attempts
     * 2. 24-month if >= 10 eligible attempts
     * 3. Lifetime if >= 10 eligible attempts
     * 4. Lifetime with limited-sample warning if 1-9 attempts
     * 5. NULL if no eligible attempts
     *
     * Same serial can appear on multiple work orders (repeat repairs).
     * Eligible attempts are counted once per work order (see SQL).
     *
     * @return array{rate:?float,window:string,sample:int}
     */
    private function selectPlanningRate(
        int $mo12Eligible,
        int $mo24Eligible,
        int $ltEligible,
        ?float $mo12Rts,
        ?float $mo24Rts,
        ?float $ltRts
    ): array {
        if ($mo12Eligible >= self::CONFIDENCE_MEDIUM) {
            return ['rate' => $mo12Rts, 'window' => '12 Month', 'sample' => $mo12Eligible];
        }
        if ($mo24Eligible >= self::CONFIDENCE_MEDIUM) {
            return ['rate' => $mo24Rts, 'window' => '24 Month', 'sample' => $mo24Eligible];
        }
        if ($ltEligible >= self::CONFIDENCE_MEDIUM) {
            return ['rate' => $ltRts, 'window' => 'Lifetime', 'sample' => $ltEligible];
        }
        if ($ltEligible >= self::CONFIDENCE_LOW) {
            return ['rate' => $ltRts, 'window' => 'Lifetime (Limited Sample)', 'sample' => $ltEligible];
        }
        return ['rate' => null, 'window' => 'None', 'sample' => 0];
    }

    private function determineConfidence(int $sampleUsed): string
    {
        if ($sampleUsed >= self::CONFIDENCE_HIGH) {
            return 'High';
        }
        if ($sampleUsed >= self::CONFIDENCE_MEDIUM) {
            return 'Medium';
        }
        if ($sampleUsed >= self::CONFIDENCE_LOW) {
            return 'Low';
        }
        return 'None';
    }

    private function checkDeterioration(?float $mo12Rts, ?float $ltRts, int $mo12Eligible, int $ltEligible): bool
    {
        if ($mo12Eligible < 1 || $ltEligible < 1 || $mo12Rts === null || $ltRts === null) {
            return false;
        }
        return ($ltRts - $mo12Rts) * 100 >= self::RATE_DETERIORATION_THRESHOLD;
    }

    private function demandHistoryStatus(int $hasDemandHistory, int $shipmentRecords, int $demand24): string
    {
        if ($hasDemandHistory === 0) {
            return 'Missing';
        }
        if ($shipmentRecords <= 0 && $demand24 <= 0) {
            return 'Confirmed Zero';
        }
        return 'Positive';
    }

    private function inventoryStatus(int $hasInventoryRecord, int $usableOnHand): string
    {
        if ($hasInventoryRecord === 0) {
            return 'Missing';
        }
        if ($usableOnHand <= 0) {
            return 'Zero Quantity';
        }
        return 'On Hand';
    }

    private function formatPercent(?float $rate): string
    {
        if ($rate === null) {
            return 'N/A';
        }
        return number_format($rate * 100, 1) . '%';
    }

    private function determineAction(
        string $cog,
        int $aOnHand,
        int $dOnHand,
        int $gOnHand,
        int $fOnHand,
        int $min,
        int $max,
        int $projectedA,
        int $netAfterBo,
        ?float $planningRate,
        string $planningWindow,
        string $confidenceFlag,
        int $backorders,
        int $hasInventoryRecord,
        int $hasDemandHistory,
        int $demand24,
        float $cavQtr,
        int $ltEligible,
        int $estimatedRecovery,
        int $purchaseExceed
    ): array {
        $action = '';
        $reason = '';
        $limitations = [];
        $purchaseQty = 0;

        $isRepairable = $this->isRepairableCog($cog);
        $isConsumable = $this->isConsumableCog($cog);
        $isUnknownCog = (!$isRepairable && !$isConsumable);

        $projectedShortageAfterBo = max(0, $min - $netAfterBo);
        $boPhrase = ($backorders > 0)
            ? " after covering {$backorders} outstanding backorder(s)"
            : '';

        if ($backorders > 0) {
            $limitations[] = 'Outstanding backorders treated as a drain on A-condition stock; A-to-BO allocation cannot be established from current data and is not double-counted';
        }

        /* Priority 1: Insufficient Data — unknown COG only.
         * Known COG 1/7 items, including zero-demand NIINs, still receive
         * the universal min/max floor and a purchase recommendation. */
        if ($isUnknownCog) {
            $action = 'Insufficient Data';
            $reason = 'COG is unknown (not 7% or 1%). Manual review required.';
            $limitations[] = 'Unknown COG';
            return $this->finishAction($action, $reason, $limitations, $purchaseQty, $dOnHand, $gOnHand);
        }

        /* Priority 2: Review Excess Inventory — only when net position
         * still meets minimum after backorders. Do not hide a buy. */
        if ($aOnHand > $max * self::EXCESS_INVENTORY_FACTOR && $netAfterBo >= $min) {
            $action = 'Review Excess Inventory';
            $reason = "A={$aOnHand} exceeds maximum={$max} by more than " . self::EXCESS_INVENTORY_FACTOR . "x. Possible overstock.";
            $limitations[] = 'Excess inventory';
            return $this->finishAction($action, $reason, $limitations, $purchaseQty, $dOnHand, $gOnHand);
        }

        /* Priority 3: Sufficient serviceable inventory (current A and
         * projected A after repairs AND backorder drain all meet min).
         * Do not initiate routine replenishment in this case. */
        if ($aOnHand >= $min && $netAfterBo >= $min) {
            if ($backorders > 0) {
                $action = 'Monitor Backorders';
                $reason = "A={$aOnHand} >= Min={$min} and projected net {$netAfterBo} still meets minimum{$boPhrase}. No purchase required.";
                return $this->finishAction($action, $reason, $limitations, $purchaseQty, $dOnHand, $gOnHand);
            }
            $action = 'No Action Required';
            $reason = "A={$aOnHand} >= Min={$min}. Maintain current stock levels.";
            return $this->finishAction($action, $reason, $limitations, $purchaseQty, $dOnHand, $gOnHand);
        }

        /* Replenishment is necessary. Default buy target is exceed-minimum. */
        $purchaseQty = $purchaseExceed;

        if ($isRepairable && $fOnHand > 0) {
            /* Repair Only — projected A meets minimum even after backorders */
            if ($planningRate !== null && $projectedShortageAfterBo <= 0) {
                $action = 'Repair Only';
                $reason = "COG 7 repairable. A={$aOnHand}, Min={$min}, F={$fOnHand}, RTS rate="
                    . $this->formatPercent($planningRate) . " ({$planningWindow}). "
                    . "Projected recovery of {$estimatedRecovery} brings A to {$projectedA}, "
                    . "meeting the minimum{$boPhrase}. Evaluate F-condition stock for in-house repair; no purchase required.";
                $purchaseQty = 0;
                return $this->finishAction($action, $reason, $limitations, $purchaseQty, $dOnHand, $gOnHand);
            }

            /* Evaluate Repair Capability — rate unknown, low, or small sample.
             * Purchase qty is still populated so the warning does not conceal the buy. */
            $rateUncertain = ($planningRate === null)
                || ($planningRate < self::LOW_REPAIR_RATE_THRESHOLD)
                || ($confidenceFlag === 'Low');

            if ($rateUncertain) {
                $action = 'Evaluate Repair Capability';
                if ($planningRate === null) {
                    $reason = "COG 7 with F={$fOnHand} stock but no eligible repair history. "
                        . "Recovery probability unknown. Evaluate capability; purchase {$purchaseExceed} "
                        . "to exceed minimum{$boPhrase} as fallback.";
                    $limitations[] = 'No repair history';
                    $limitations[] = 'Unknown success rate';
                } else {
                    $reason = "COG 7 with F={$fOnHand}, RTS rate="
                        . $this->formatPercent($planningRate) . " (confidence: {$confidenceFlag}, {$planningWindow}). "
                        . "Rate is low or sample is small. Assess repair capability; purchase {$purchaseExceed} "
                        . "to exceed minimum{$boPhrase} as fallback.";
                    $limitations[] = 'Low repair rate or sample size';
                }
                return $this->finishAction($action, $reason, $limitations, $purchaseQty, $dOnHand, $gOnHand);
            }

            /* Repair and Purchase — rate reliable, still short after projected repairs + BOs */
            $action = 'Repair and Purchase';
            $reason = "COG 7 repairable. A={$aOnHand}, Min={$min}, F={$fOnHand}, RTS rate="
                . $this->formatPercent($planningRate) . " ({$planningWindow}). "
                . "Recover {$estimatedRecovery}, projected A={$projectedA}, net after backorders={$netAfterBo}. "
                . "Purchase {$purchaseExceed} to exceed minimum{$boPhrase}.";
            $limitations[] = 'Repair and purchase required';
            return $this->finishAction($action, $reason, $limitations, $purchaseQty, $dOnHand, $gOnHand);
        }

        /* COG 7 without F stock, or consumable */
        $target = $isConsumable ? 'Consumable' : 'Repairable without F-condition stock';
        $zeroDemandNote = ($planningWindow === 'None' && $cavQtr <= 0 && $demand24 <= 0)
            ? ' Zero planning demand; universal stock floor applies.'
            : '';
        $action = 'Purchase';
        $reason = "{$target}. A={$aOnHand}, Min={$min}. Purchase {$purchaseExceed} to exceed minimum{$boPhrase}.{$zeroDemandNote}";
        return $this->finishAction($action, $reason, $limitations, $purchaseQty, $dOnHand, $gOnHand);
    }

    /**
     * Append D/G review as a supplemental recommendation without changing
     * the primary action or concealing a purchase quantity.
     */
    private function finishAction(
        string $action,
        string $reason,
        array $limitations,
        int $purchaseQty,
        int $dOnHand,
        int $gOnHand
    ): array {
        if ($dOnHand > 0 || $gOnHand > 0) {
            $reason .= " Also review D={$dOnHand} / G={$gOnHand} condition stock as a supplemental source.";
            $limitations[] = 'Review D/G-condition inventory';
        }

        $limitations = array_values(array_unique($limitations));

        return [
            'action' => $action,
            'reason' => $reason,
            'limitations' => implode('; ', $limitations),
            'purchaseQty' => $purchaseQty,
        ];
    }

    /* ===================================================================
     * SQL QUERY BUILDER
     * =================================================================== */

    /**
     * Accept the tab view name or the legacy boolean top-20 flag.
     */
    private function normalizeRankMode($rankMode): string
    {
        if ($rankMode === true || $rankMode === 1) {
            return self::RANK_CAV;
        }
        if ($rankMode === false || $rankMode === 0 || $rankMode === null || $rankMode === '') {
            return self::RANK_ALL;
        }

        $rankMode = strtolower((string)$rankMode);
        if (in_array($rankMode, [self::RANK_CAV, self::RANK_MESC, self::RANK_ALL], true)) {
            return $rankMode;
        }

        return self::RANK_CAV;
    }

    /**
     * @return array{0:string,1:array}
     */
    private function buildQuery(?string $selectedProgram, string $rankMode): array
    {
        $params = [];
        $minDate = self::MIN_VALID_HISTORY_DATE;
        $shipMonths = (int)(self::SHIP_DEMAND_QUARTERS * 3);

        if ($selectedProgram !== null && $selectedProgram !== '') {
            $edlFrom = "
                FROM lms21_edl_el1 l
                INNER JOIN SYS_program_mapping pm
                    ON l.zzlrcstock = pm.source_program
                WHERE pm.normalized_program = ?
            ";
            $params[] = $selectedProgram;
        } else {
            $edlFrom = "
                FROM lms21_edl_el1 l
            ";
        }

        $limitSql = ($rankMode === self::RANK_ALL)
            ? ''
            : ' LIMIT ' . (int)self::TOP_N_DEMAND_DRIVERS;

        /*
         * MESC ranking uses 15-month shipped qty (same numerator as
         * 5-Qtr Demand). The divisor is constant, so ORDER BY demand_15mo
         * is equivalent to ordering by Avg_Quarterly_Demand_5qtr.
         */
        if ($rankMode === self::RANK_MESC) {
            $orderSql = 'ORDER BY COALESCE(d.demand_15mo, 0) DESC, COALESCE(l.iras_value, 0) DESC, l.niin';
        } else {
            $orderSql = 'ORDER BY COALESCE(l.iras_value, 0) DESC, COALESCE(d.demand_15mo, 0) DESC, l.niin';
        }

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
                {$edlFrom}
            ),
            inventory_agg AS (
                SELECT
                    inv.niin AS NIIN,
                    MAX(NULLIF(TRIM(inv.description), '')) AS nomen,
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
                             AND req.date_shipped IS NOT NULL
                             AND req.date_shipped > '{$minDate}'
                             AND req.date_shipped <= CURDATE()
                             AND req.date_shipped >= DATE_SUB(CURDATE(), INTERVAL 3 MONTH)
                        THEN req.qty ELSE 0 END) AS demand_3mo,
                    SUM(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                             AND req.date_shipped IS NOT NULL
                             AND req.date_shipped > '{$minDate}'
                             AND req.date_shipped <= CURDATE()
                             AND req.date_shipped >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                        THEN req.qty ELSE 0 END) AS demand_6mo,
                    SUM(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                             AND req.date_shipped IS NOT NULL
                             AND req.date_shipped > '{$minDate}'
                             AND req.date_shipped <= CURDATE()
                             AND req.date_shipped >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                        THEN req.qty ELSE 0 END) AS demand_12mo,
                    SUM(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                             AND req.date_shipped IS NOT NULL
                             AND req.date_shipped > '{$minDate}'
                             AND req.date_shipped <= CURDATE()
                             AND req.date_shipped >= DATE_SUB(CURDATE(), INTERVAL {$shipMonths} MONTH)
                        THEN req.qty ELSE 0 END) AS demand_15mo,
                    SUM(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                             AND req.date_shipped IS NOT NULL
                             AND req.date_shipped > '{$minDate}'
                             AND req.date_shipped <= CURDATE()
                             AND req.date_shipped >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
                        THEN req.qty ELSE 0 END) AS demand_24mo,
                    SUM(CASE WHEN req.status = 'BACKORDERED' THEN req.qty ELSE 0 END) AS backorders,
                    MAX(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                             AND req.date_shipped IS NOT NULL
                             AND req.date_shipped > '{$minDate}'
                             AND req.date_shipped <= CURDATE()
                        THEN req.date_shipped END) AS last_shipment,
                    COUNT(CASE WHEN req.status IN ('SHIPPED', 'B/O SHIPPED')
                               AND req.date_shipped IS NOT NULL
                               AND req.date_shipped > '{$minDate}'
                               AND req.date_shipped <= CURDATE()
                          THEN 1 END) AS shipment_records,
                    COUNT(*) AS requisition_records,
                    MAX(NULLIF(TRIM(req.nomen), '')) AS nomen
                FROM cav_requisitions req
                GROUP BY req.niin
            ),
            repair_ranked AS (
                SELECT
                    r.niin,
                    r.wono,
                    r.serialno,
                    r.materialcode,
                    r.hours,
                    r.transactiondate,
                    r.id,
                    ROW_NUMBER() OVER (
                        PARTITION BY
                            r.niin,
                            CASE
                                WHEN r.wono IS NULL OR TRIM(r.wono) = '' THEN CONCAT('ID:', r.id)
                                ELSE TRIM(r.wono)
                            END
                        ORDER BY r.transactiondate DESC, r.id DESC
                    ) AS rn
                FROM repairs r
                WHERE r.niin IS NOT NULL
                  AND r.niin <> ''
                  AND r.transactiondate IS NOT NULL
                  AND r.transactiondate > '{$minDate}'
                  AND r.transactiondate <= CURDATE()
            ),
            repair_deduped AS (
                SELECT *
                FROM repair_ranked
                WHERE rn = 1
            ),
            repair_raw AS (
                SELECT
                    r.niin AS NIIN,
                    COUNT(*) AS total_records
                FROM repairs r
                WHERE r.niin IS NOT NULL AND r.niin <> ''
                GROUP BY r.niin
            ),
            repair_lifetime AS (
                SELECT
                    d.niin AS NIIN,
                    COUNT(CASE WHEN d.materialcode IN ('A','D','G','F','H') THEN 1 END) AS eligible_attempts,
                    COUNT(CASE WHEN d.materialcode IN ('A','D','G') THEN 1 END) AS tech_successes,
                    COUNT(CASE WHEN d.materialcode = 'A' THEN 1 END) AS rts_successes,
                    COUNT(CASE WHEN d.materialcode IN ('D','G') THEN 1 END) AS pending_parts,
                    COUNT(CASE WHEN d.materialcode IN ('F','H') THEN 1 END) AS failures,
                    AVG(CASE WHEN d.materialcode IN ('A','D','G') THEN d.hours END) AS avg_hours_success,
                    AVG(CASE WHEN d.materialcode IN ('F','H') THEN d.hours END) AS avg_hours_fail,
                    MAX(d.transactiondate) AS last_repair,
                    MAX(CASE WHEN d.materialcode IN ('A','D','G') THEN d.transactiondate END) AS last_success,
                    COUNT(DISTINCT CASE WHEN d.serialno IS NOT NULL AND d.serialno <> '0000' THEN d.serialno END) AS distinct_assets
                FROM repair_deduped d
                GROUP BY d.niin
            ),
            repair_12mo AS (
                SELECT
                    d.niin AS NIIN,
                    COUNT(CASE WHEN d.materialcode IN ('A','D','G','F','H') THEN 1 END) AS eligible_attempts_12mo,
                    COUNT(CASE WHEN d.materialcode IN ('A','D','G') THEN 1 END) AS tech_successes_12mo,
                    COUNT(CASE WHEN d.materialcode = 'A' THEN 1 END) AS rts_successes_12mo
                FROM repair_deduped d
                WHERE d.transactiondate >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                GROUP BY d.niin
            ),
            repair_24mo AS (
                SELECT
                    d.niin AS NIIN,
                    COUNT(CASE WHEN d.materialcode IN ('A','D','G','F','H') THEN 1 END) AS eligible_attempts_24mo,
                    COUNT(CASE WHEN d.materialcode IN ('A','D','G') THEN 1 END) AS tech_successes_24mo,
                    COUNT(CASE WHEN d.materialcode = 'A' THEN 1 END) AS rts_successes_24mo
                FROM repair_deduped d
                WHERE d.transactiondate >= DATE_SUB(CURDATE(), INTERVAL 24 MONTH)
                GROUP BY d.niin
            )
            SELECT
                l.niin AS `NIIN`,
                COALESCE(
                    NULLIF(TRIM(i.nomen), ''),
                    NULLIF(TRIM(d.nomen), ''),
                    NULLIF(TRIM(l.nomen), '')
                ) AS `NOMEN`,
                l.zzcog AS `COG`,
                l.iras_value AS `CAV_QTRDEMAND`,
                COALESCE(i.a_onhand, 0) AS `A OnHand`,
                COALESCE(i.d_onhand, 0) AS `D OnHand`,
                COALESCE(i.g_onhand, 0) AS `G OnHand`,
                COALESCE(i.f_onhand, 0) AS `F OnHand`,
                COALESCE(d.demand_3mo, 0) AS `Demand_3mo`,
                COALESCE(d.demand_6mo, 0) AS `Demand_6mo`,
                COALESCE(d.demand_12mo, 0) AS `Demand_12mo`,
                COALESCE(d.demand_15mo, 0) AS `Demand_15mo`,
                COALESCE(d.demand_24mo, 0) AS `Demand_24mo`,
                COALESCE(d.backorders, 0) AS `Outstanding_Backorders`,
                d.last_shipment AS `Last_Shipment_Date`,
                COALESCE(d.shipment_records, 0) AS `Shipment_Records`,
                CASE WHEN d.requisition_records IS NULL THEN 0 ELSE 1 END AS `Has_Demand_History`,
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
                COALESCE(rr.total_records, 0) AS `Total_Repair_Records`,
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
            LEFT JOIN repair_raw rr ON l.niin = rr.NIIN
            WHERE l.rn = 1
            {$orderSql}
            {$limitSql}
        ";

        return [$sql, $params];
    }
}
