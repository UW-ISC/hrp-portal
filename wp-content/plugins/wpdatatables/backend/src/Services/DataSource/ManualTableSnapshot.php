<?php

namespace WPDataTables\Services\DataSource;

use WDTException;

defined('ABSPATH') or die('Access denied.');

/**
 * A copy of a manual table (rows and column settings) taken before a file
 * import replaces it, so a failed import can put the table back.
 *
 * MySQL commits ALTER TABLE at once, so a transaction cannot undo the
 * column changes of "Replace the entire table"; restoring this copy does.
 * Tables in the WordPress database only.
 */
class ManualTableSnapshot
{
    /** @var int */
    private $tableId;

    /** @var string */
    private $tableName;

    /** @var string */
    private $backupName;

    /** @var array */
    private $columns = array();

    /** @var int|null */
    private $autoIncrement = null;

    /** @var int */
    private $errorCount = 0;

    /** @var bool */
    private $suppressedErrors = false;

    /**
     * @param int $tableId
     * @param string $tableName
     */
    private function __construct($tableId, $tableName)
    {
        global $wpdb;

        $this->tableId = (int)$tableId;
        $this->tableName = (string)$tableName;
        $this->backupName = $wpdb->prefix . 'wdt_import_backup_' . $this->tableId;
    }

    /**
     * Copies the table rows and its column settings.
     *
     * @param int $tableId
     * @param string $tableName
     *
     * @return self
     * @throws WDTException when the copy cannot be made; nothing has changed then.
     */
    public static function take($tableId, $tableName)
    {
        global $wpdb;

        $snapshot = new self($tableId, $tableName);
        $table = $snapshot->quote($snapshot->tableName);
        $backup = $snapshot->quote($snapshot->backupName);

        $wpdb->query("DROP TABLE IF EXISTS {$backup}");
        if (false === $wpdb->query("CREATE TABLE {$backup} LIKE {$table}")
            || false === $wpdb->query("INSERT INTO {$backup} SELECT * FROM {$table}")
        ) {
            $wpdb->query("DROP TABLE IF EXISTS {$backup}");
            throw new WDTException(esc_html__('The table could not be backed up before the import, so nothing was changed.', 'wpdatatables'));
        }

        $snapshot->columns = (array)$wpdb->get_results(
            $wpdb->prepare("SELECT * FROM {$wpdb->prefix}wpdatatables_columns WHERE table_id = %d", $snapshot->tableId),
            ARRAY_A
        );
        $autoIncrement = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s",
                $snapshot->tableName
            )
        );
        $snapshot->autoIncrement = $autoIncrement !== null ? (int)$autoIncrement : null;

        return $snapshot;
    }

    /**
     * Starts recording database errors. They are kept out of the output,
     * where they would break the AJAX JSON response.
     *
     * @return void
     */
    public function watchErrors()
    {
        global $wpdb, $EZSQL_ERROR;

        $this->errorCount = is_array($EZSQL_ERROR) ? count($EZSQL_ERROR) : 0;
        $this->suppressedErrors = $wpdb->suppress_errors(true);
    }

    /**
     * @return string|null The first database error since watchErrors().
     */
    public function firstError()
    {
        global $EZSQL_ERROR;

        if (!is_array($EZSQL_ERROR) || count($EZSQL_ERROR) <= $this->errorCount) {
            return null;
        }

        return (string)$EZSQL_ERROR[$this->errorCount]['error_str'];
    }

    /**
     * Puts the rows, the table structure and the column settings back.
     *
     * @return void
     */
    public function restore()
    {
        global $wpdb;

        $table = $this->quote($this->tableName);
        $backup = $this->quote($this->backupName);

        $wpdb->query("DROP TABLE IF EXISTS {$table}");
        if (false !== $wpdb->query("RENAME TABLE {$backup} TO {$table}") && $this->autoIncrement) {
            $wpdb->query("ALTER TABLE {$table} AUTO_INCREMENT = " . (int)$this->autoIncrement);
        }

        $wpdb->delete($wpdb->prefix . 'wpdatatables_columns', array('table_id' => $this->tableId), array('%d'));
        foreach ($this->columns as $column) {
            $wpdb->insert($wpdb->prefix . 'wpdatatables_columns', $column);
        }

        $this->stopWatching();
    }

    /**
     * The import worked: drops the copy.
     *
     * @return void
     */
    public function discard()
    {
        global $wpdb;

        $wpdb->query('DROP TABLE IF EXISTS ' . $this->quote($this->backupName));
        $this->stopWatching();
    }

    /**
     * @return void
     */
    private function stopWatching()
    {
        global $wpdb;

        $wpdb->suppress_errors($this->suppressedErrors);
    }

    /**
     * @param string $name
     *
     * @return string
     */
    private function quote($name)
    {
        return '`' . str_replace('`', '``', $name) . '`';
    }
}
