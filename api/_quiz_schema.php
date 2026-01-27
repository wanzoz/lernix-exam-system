<?php
/**
 * Helper utilities to work with varying DB schemas.
 * Uses information_schema to detect tables/columns in the current database.
 */

function quizdb_pick_table(mysqli $conn, array $names): ?string {
    // Case-insensitive match (helps on schemas with odd casing)
    $stmt = $conn->prepare("
        SELECT table_name
        FROM information_schema.tables
        WHERE table_schema = DATABASE() AND LOWER(table_name) = LOWER(?)
        LIMIT 1
    ");
    foreach ($names as $name) {
        $stmt->bind_param("s", $name);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row && isset($row["table_name"])) {
            return (string)$row["table_name"];
        }
    }
    return null;
}

/**
 * @return array<string, array{column_name:string,is_nullable:string,column_default:mixed,data_type:string}>
 */
function quizdb_columns(mysqli $conn, string $table): array {
    $stmt = $conn->prepare("
        SELECT column_name, is_nullable, column_default, data_type
        FROM information_schema.columns
        WHERE table_schema = DATABASE() AND LOWER(table_name) = LOWER(?)
    ");
    $stmt->bind_param("s", $table);
    $stmt->execute();
    $res = $stmt->get_result();

    $out = [];
    while ($row = $res->fetch_assoc()) {
        $out[$row["column_name"]] = $row;
    }
    return $out;
}

function quizdb_pick_column(array $columns, array $candidates): ?string {
    foreach ($candidates as $c) {
        // Exact match first
        if (isset($columns[$c])) return $c;

        // Case-insensitive match
        $lc = strtolower((string)$c);
        foreach ($columns as $name => $_row) {
            if (strtolower((string)$name) === $lc) return (string)$name;
        }
    }
    return null;
}

function quizdb_is_nullable(array $col): bool {
    return strtoupper((string)($col["is_nullable"] ?? "NO")) === "YES";
}

