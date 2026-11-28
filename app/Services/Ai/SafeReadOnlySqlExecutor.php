<?php

namespace App\Services\Ai;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * SafeReadOnlySqlExecutor
 *
 * 5-layer security sandbox for AI-generated read-only SQL queries:
 *  1. Single-statement SELECT / WITH only (no comments, no stacked semicolons)
 *  2. Hard keyword blacklist (INSERT/UPDATE/DELETE/DROP/ALTER/OUTFILE/SLEEP/etc.)
 *  3. Strict 24-table business whitelist (blocks users, sessions, tokens, cache, audit_logs, settings)
 *  4. Role-based branch_id scope enforcement for non-global users
 *  5. Automatic LIMIT 100 cap + execution timing
 */
class SafeReadOnlySqlExecutor
{
    public const MAX_ROWS = 100;

    /** @var list<string> */
    public const ALLOWED_TABLES = [
        'branches',
        'units',
        'categories',
        'brands',
        'products',
        'suppliers',
        'product_suppliers',
        'customers',
        'inventory',
        'purchase_orders',
        'purchase_order_items',
        'purchases',
        'inventory_batches',
        'inventory_transactions',
        'stock_transfers',
        'sales',
        'sale_items',
        'sale_item_batches',
        'discounts',
        'product_promotions',
        'model_runs',
        'demand_forecasts',
        'stock_predictions',
        'sales_anomalies',
        'market_basket_rules',
        'ai_recommendations',
        'cycle_counts',
        'markdown_recommendations',
    ];

    /** @var list<string> */
    protected const BRANCH_SCOPED_TABLES = [
        'sales',
        'inventory',
        'inventory_batches',
        'inventory_transactions',
        'purchase_orders',
        'demand_forecasts',
        'stock_predictions',
        'sales_anomalies',
        'cycle_counts',
        'markdown_recommendations',
    ];

    /** @var list<string> */
    protected const FORBIDDEN_KEYWORDS = [
        'INSERT',
        'UPDATE',
        'DELETE',
        'DROP',
        'ALTER',
        'TRUNCATE',
        'CREATE',
        'REPLACE',
        'RENAME',
        'GRANT',
        'REVOKE',
        'CALL',
        'EXECUTE',
        'PREPARE',
        'DEALLOCATE',
        'LOAD_FILE',
        'OUTFILE',
        'DUMPFILE',
        'SLEEP',
        'BENCHMARK',
        'LOCK',
        'UNLOCK',
        'SET',
        'SHOW',
        'DESCRIBE',
        'EXPLAIN',
        'HANDLER',
        'INFORMATION_SCHEMA',
        'PERFORMANCE_SCHEMA',
        'MYSQL',
    ];

    /**
     * Validate and sanitize an AI-generated SQL query without executing it.
     *
     * @return array{sql: string, tables_used: list<string>}
     */
    public function validateAndSanitize(string $rawSql, ?User $user = null): array
    {
        $sql = trim($rawSql);

        // Strip markdown code fences if the model included them
        if (str_starts_with($sql, '```')) {
            $sql = preg_replace('/^```(?:sql)?\s*|\s*```$/is', '', $sql) ?? $sql;
            $sql = trim($sql);
        }

        // Allow at most one trailing semicolon
        $sql = rtrim($sql, " \t\n\r\0\x0B;");

        if ($sql === '') {
            throw new InvalidArgumentException('Empty SQL query.');
        }

        // Layer 1: No SQL comments or stacked statements
        if (preg_match('/(--|\/\*|\*\/|#)/', $sql)) {
            throw new InvalidArgumentException('SQL comments are not allowed.');
        }
        if (str_contains($sql, ';')) {
            throw new InvalidArgumentException('Multiple SQL statements are not allowed.');
        }
        if (!preg_match('/^\s*(SELECT|WITH)\b/i', $sql)) {
            throw new InvalidArgumentException('Only read-only SELECT queries are permitted.');
        }

        // Layer 2: Forbidden keyword check (outside single-quoted string literals)
        $withoutStrings = preg_replace("/'(?:''|[^'])*'/", "''", $sql) ?? $sql;
        foreach (self::FORBIDDEN_KEYWORDS as $kw) {
            if (preg_match('/\b' . preg_quote($kw, '/') . '\b/i', $withoutStrings)) {
                throw new InvalidArgumentException("Forbidden SQL keyword detected: {$kw}.");
            }
        }
        if (preg_match('/\bINTO\s+(OUTFILE|DUMPFILE|@)/i', $withoutStrings)) {
            throw new InvalidArgumentException('INTO clauses are not permitted.');
        }

        // Layer 3: Strict table whitelist (collect CTE names so WITH aliases are allowed)
        $cteNames = [];
        if (preg_match_all('/\b(?:WITH|,)\s+`?([a-zA-Z_][a-zA-Z0-9_]*)`?\s+AS\s*\(/i', $withoutStrings, $cteMatches)) {
            foreach ($cteMatches[1] as $cte) {
                $cteNames[] = strtolower($cte);
            }
        }

        $tablesUsed = [];
        if (preg_match_all('/\b(?:FROM|JOIN)\s+`?(?:[a-zA-Z_][a-zA-Z0-9_]*\.)?([a-zA-Z_][a-zA-Z0-9_]*)`?/i', $withoutStrings, $tableMatches)) {
            foreach ($tableMatches[1] as $tbl) {
                $lower = strtolower($tbl);
                if (in_array($lower, $cteNames, true)) {
                    continue;
                }
                if (!in_array($lower, self::ALLOWED_TABLES, true)) {
                    throw new InvalidArgumentException("Access to table '{$lower}' is not permitted.");
                }
                $tablesUsed[] = $lower;
            }
        }
        $tablesUsed = array_values(array_unique($tablesUsed));

        if (empty($tablesUsed)) {
            throw new InvalidArgumentException('Query must reference at least one whitelisted business table.');
        }

        // Layer 4: Branch scope verification for non-global roles
        if ($user && !$user->isSuperAdmin() && !$user->hasRole(['system-analyst', 'purchase-manager'])) {
            $userBranchId = (int) ($user->branch_id ?? 0);
            $touchesBranchTable = !empty(array_intersect($tablesUsed, self::BRANCH_SCOPED_TABLES));
            if ($touchesBranchTable && $userBranchId > 0) {
                if (!preg_match('/\bbranch_id\s*=\s*' . $userBranchId . '\b/i', $withoutStrings)) {
                    throw new InvalidArgumentException("Query must be restricted to your assigned branch (branch_id = {$userBranchId}).");
                }
            }
        }

        // Layer 5: Enforce LIMIT <= MAX_ROWS
        if (preg_match('/\bLIMIT\s+(\d+)(?:\s*,\s*(\d+))?/i', $sql, $limitMatch)) {
            $limitVal = isset($limitMatch[2]) && $limitMatch[2] !== '' ? (int) $limitMatch[2] : (int) $limitMatch[1];
            if ($limitVal > self::MAX_ROWS) {
                $sql = preg_replace('/\bLIMIT\s+\d+(?:\s*,\s*\d+)?/i', 'LIMIT ' . self::MAX_ROWS, $sql, 1) ?? $sql;
            }
        } else {
            $sql .= ' LIMIT ' . self::MAX_ROWS;
        }

        return [
            'sql' => $sql,
            'tables_used' => $tablesUsed,
        ];
    }

    /**
     * Validate and execute a read-only SQL query safely.
     *
     * @return array{sql: string, tables_used: list<string>, columns: list<string>, rows: list<array<string, mixed>>, count: int, execution_time_ms: float}
     */
    public function execute(string $rawSql, ?User $user = null): array
    {
        $validated = $this->validateAndSanitize($rawSql, $user);
        $sql = $validated['sql'];

        $start = microtime(true);

        $rawRows = DB::select($sql);

        $elapsedMs = round((microtime(true) - $start) * 1000, 2);

        $rows = array_map(static fn ($row) => (array) $row, $rawRows);
        $columns = !empty($rows) ? array_keys($rows[0]) : [];

        return [
            'sql' => $sql,
            'tables_used' => $validated['tables_used'],
            'columns' => $columns,
            'rows' => $rows,
            'count' => count($rows),
            'execution_time_ms' => $elapsedMs,
        ];
    }
}
