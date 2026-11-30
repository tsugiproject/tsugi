<?php

namespace Tsugi\Util;

use \Tsugi\Util\U;
use \Tsugi\Util\PS;
use \Tsugi\Util\PDOXStatement;

/**
 * This is our "improved" version of PDO
 *
 * The PDOX class adds a number of non-trivial convienence methods
 * to the underlying PHP PDO class.   These methods combine several
 * PDO calls into a single call for common patterns and add far more
 * extensive error checking and simpler error handling.
 *
 * The primary value is in the queryReturnError() function which
 * combines prepare() and execute() as well as adding in extensive
 * error checking.
 * It turns out that to properly check all of the return values
 * and possible errors which can happen using prepare() and execute()
 * is really challenging and not even obvious from the PDO documentation.
 * So we have collected all that wisdom into this method and then use
 * it throughout Tsugi.
 *
 * The rest of the methods are convienence methods to combine common
 * multi-step operations into a single call to make tool code more readable.
 *
 * While this seems to be bending over backwards, It makes the calling
 * code very succinct as follows:
 *
 *     $stmt = $PDOX->queryDie(
 *         "INSERT INTO .... ",
 *         array('SHA' => $userSHA, ... )
 *     );
 *     if ( $stmt->success) $profile_id = $PDOX->lastInsertId();
 *
 * Whilst many of these methods seem focused on calling the die() function,
 * the only time that die() is called is when there is an SQL syntax error.
 * Not finding a record is non-fatal.  In general SQL syntax errors only
 * happen during development (if you are doing it right) so you might as
 * well die() if there is an SQL syntax error as it most likely indicates
 * a coding bug rather than a runtime user error or missing data problem.
 *
 */
class PDOX extends \PDO {

    /**
     * Threshold for logging slow queries - 0 means don't log
     */
    public $slow_query = 0;
    public $PDOX_LastSqlQuery = False;
    public $PDOX_LastInsertStatement = False;

    /**
     * Array of meta entries
     */
    public $PDOX_MetaEntries = array();

    private $PDOX_upsert_marker = '/* upsert */';

    public $sqlPatch;

    /**
     * Prepare and execute an SQL query with lots of error checking.
     *
     * This routine will call prepare() and then execute() with the
     * resulting PDOStatement and return the PDOStatement.
     * If the prepare() fails, we fake up a stdClass() with a few
     * fields that mimic a simple failed execute().
     *
     *     $stmt->errorCode
     *     $stmt->errorInfo
     *
     * We also augment the real or fake PDOStatement with these fields:
     *
     *     $stmt->success
     *     $stmt->ellapsed_time
     *     $stmt->errorImplode
     *
     * <var>$stmt->success</var> is TRUE/FALSE based on the success of the operation
     * to simplify error checking
     *
     * <var>$stmt->ellapsed_time</var> includes the length of time the query took
     *
     * <var>$stmt->errorImplode</var> an imploded version of errorInfo suitable for
     * dropping into a log.
     *
     * @param $sql The SQL to execute in a string.
     * @param $arr An optional array of the substitition values if needed by the query
     * @param $error_log Indicates whether or not errors are to be logged. Default is TRUE.
     * @return \PDOStatement  This is either the real PDOStatement from the prepare() call
     * or a stdClass mocked to have error indications as described above.
     */
    function queryReturnError($sql, $arr=FALSE, $error_log=TRUE) {
        $this->PDOX_LastSqlQuery = False;
        if ( self::isInsertStatement($sql) ) {
            $this->PDOX_LastInsertStatement = False;
            if ( strpos($sql, $this->PDOX_upsert_marker) === false ) {
                return self::upsertGetPKReturnError($sql, $arr, $error_log);
            }
        }
        return self::queryReturnErrorInternal($sql, $arr, $error_log);
    }

    function queryReturnErrorInternal($sql, $arr=FALSE, $error_log=TRUE) {
        // Save attributes we will override
        $errormode = $this->getAttribute(\PDO::ATTR_ERRMODE);
        if ( $errormode != \PDO::ERRMODE_EXCEPTION) {
            $this->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        }

        $statement_class = $this->getAttribute(\PDO::ATTR_STATEMENT_CLASS);
        $this->setAttribute(\PDO::ATTR_STATEMENT_CLASS , ['\Tsugi\Util\PDOXStatement', [&$this]]);

        $q = FALSE;
        $success = FALSE;
        $message = '';
        if ( $arr !== FALSE && ! is_array($arr) ) $arr = Array($arr);


        $start = microtime(true);
        // debug_log($sql, $arr);

        // Optionally patch the SQL to support different variants
        $todo = array();
        $todo[] = $sql;
        if ( isset($this->sqlPatch) && is_callable($this->sqlPatch) ) {
            $func = $this->sqlPatch;
            $check = $func($this, $sql);
            if ( is_array($check) ) {
                $todo = $check;
            } else {
                $todo = array();
                $todo[] = $check;
            }
        }

        try {
            foreach($todo as $query) {
                $q = $this->prepare($query);
                if ( $arr === FALSE ) {
                    $success = $q->execute();
                } else {
                    $success = $q->execute($arr);
                }
                if ( ! $success ) break;
            }
        } catch(\Exception $e) {
            $success = FALSE;
            $message = $e->getMessage();
            if ( $error_log ) error_log($message);
        }
        if ( ! is_object($q) ) {
            // PDOStatement subclasses cannot be constructed here. Their constructor is protected.
            $q = new \stdClass();
        }
        $q->success = $success;
        if ( self::isInsertStatement($sql) && $q->success ) $this->PDOX_LastInsertStatement = $q;
        $q->ellapsed_time = microtime(true)-$start;
        if ( $this->slow_query < 0 || ($this->slow_query > 0 && $q->ellapsed_time > $this->slow_query ) ) {
            $dbt = U::getCaller(2);
            $caller_uri = U::get($_SERVER,'REQUEST_URI');
            error_log("PDOX Slow Query:".$q->ellapsed_time.' '.$caller_uri.' '.$dbt.' '.$sql);
        }

        // In case we build this...
        $q->errorCodeOverride = '42000';
        $q->errorInfoOverride = Array('42000', '42000', $message);
        $q->errorImplode = implode(':',$q->errorInfoOverride);
        $q->sqlQuery = implode('; ', $todo);
        $this->PDOX_LastSqlQuery = $q->sqlQuery;

        $q->sqlOriginalQuery = $sql;
        // Restore ERRMODE if we changed it
        if ( $errormode != \PDO::ERRMODE_EXCEPTION) {
            $this->setAttribute(\PDO::ATTR_ERRMODE, $errormode);
        }

        $this->setAttribute(\PDO::ATTR_STATEMENT_CLASS , $statement_class);

        return $q;
    }

    /**
     * Prepare and execute an SQL query or die() in the attempt.
     *
     * @param $sql The SQL to execute in a string.  If the SQL is badly formed this function will die.
     * @param $arr An optional array of the substitition values if needed by the query
     * @param $error_log Indicates whether or not errors are to be logged. Default is TRUE.
     * @return \PDOStatement  This is either the real PDOStatement from the prepare() call
     * or a stdClass mocked to have error indications as described above.
     */
    function queryDie($sql, $arr=FALSE, $error_log=TRUE) {
        global $CFG;
        $stmt = self::queryReturnError($sql, $arr, $error_log);
        if ( ! $stmt->success ) {
            error_log("Sql Failure:".$stmt->errorImplode." ".$sql);
            // $stmt->closeCursor();
            if ( $CFG->DEVELOPER ) {
                die($stmt->errorImplode); // with error_log
            } else {
                die('Internal database error');
            }
        }
        return $stmt;
    }

    /**
     * Prepare and execute an SQL query and retrieve a single row.
     *
     * @param $sql The SQL to execute in a string.  If the SQL is badly formed this function will die.
     * @param $arr An optional array of the substitition values if needed by the query
     * @param $error_log Indicates whether or not errors are to be logged. Default is TRUE.
     * @return array This is either the row that was returned or FALSE if no rows were
     * returned.
     */
    function rowDie($sql, $arr=FALSE, $error_log=TRUE) {
        $stmt = self::queryDie($sql, $arr, $error_log);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return $row;
    }

    /**
     * Prepare and execute an SQL query and retrieve all the rows as an array
     *
     * While this might seem like a bad idea, the coding style for Tsugi is
     * to make every query a paged query with a limited number of records to
     * be retrieved to in most cases, it is quite reasonable to retrieve
     * 10-30 rows into an array.
     *
     * If code wants to stream the results of a query, they should do their
     * own query and loop through the rows in their own code.
     *
     * @param $sql The SQL to execute in a string.  If the SQL is badly formed this function will die.
     * @param $arr An optional array of the substitition values if needed by the query
     * @param $error_log Indicates whether or not errors are to be logged. Default is TRUE.
     * @return array This is either the rows that were retrieved or or an empty array
     * if there were no rows.
     */
    function allRowsDie($sql, $arr=FALSE, $error_log=TRUE) {
        $stmt = self::queryDie($sql, $arr, $error_log);
        $rows = array();
        while ( $row = $stmt->fetch(\PDO::FETCH_ASSOC) ) {
            array_push($rows, $row);
        }
        $stmt->closeCursor();
        return $rows;
    }

    /**
     * Same rows as allRowsDie(), but a failed query returns false.
     * The caller decides whether that failure is fatal.
     *
     * @return array|false
     */
    function allRows($sql, $arr=FALSE, $error_log=TRUE) {
        $stmt = self::queryReturnError($sql, $arr, $error_log);
        if ( ! $stmt->success ) return false;
        $rows = array();
        while ( $row = $stmt->fetch(\PDO::FETCH_ASSOC) ) {
            $rows[] = $row;
        }
        $stmt->closeCursor();
        return $rows;
    }

    /**
     * Same as queryDie(), but a failed query throws instead of exiting.
     *
     * Not finding a row is not a failure. The caller still has to fetch.
     *
     * @param string $sql
     * @param array|false $arr
     * @param bool $error_log
     * @return \PDOStatement
     */
    function queryThrow($sql, $arr=FALSE, $error_log=TRUE) {
        $stmt = self::queryReturnError($sql, $arr, $error_log);
        if ( ! is_object($stmt) || ! $stmt->success ) {
            $detail = (is_object($stmt) && isset($stmt->errorImplode)) ? (string) $stmt->errorImplode : 'query failed';
            if ( $error_log ) {
                error_log('Sql Failure:'.$detail.' '.$sql);
            }
            throw new \RuntimeException($detail);
        }
        return $stmt;
    }

    /**
     * One row, or false when the query succeeds and matches nothing.
     *
     * A failed query throws.
     *
     * @param string $sql
     * @param array|false $arr
     * @param bool $error_log
     * @return array|false
     */
    function rowThrow($sql, $arr=FALSE, $error_log=TRUE) {
        $stmt = $this->queryThrow($sql, $arr, $error_log);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return $row === false ? false : $row;
    }

    /**
     * Every row. An empty result is an empty array.
     *
     * A failed query throws.
     *
     * @param string $sql
     * @param array|false $arr
     * @param bool $error_log
     * @return array<int, array>
     */
    function allRowsThrow($sql, $arr=FALSE, $error_log=TRUE) {
        $stmt = $this->queryThrow($sql, $arr, $error_log);
        $rows = array();
        while ( $row = $stmt->fetch(\PDO::FETCH_ASSOC) ) {
            $rows[] = $row;
        }
        $stmt->closeCursor();
        return $rows;
    }

    //  TODO: Sample return data

    /**
     * Retrieve the metadata for a table.
     */
    function metadata($tablename) {
        $sql = "SHOW COLUMNS FROM ".$tablename;
        $stmt = self::queryReturnErrorInternal($sql);
        if ( $stmt->success ) {
            $retval= $stmt->fetchAll();
            if ( count($retval) == 0 ) $retval = false;
        } else {
            $retval = false;
        }
        $stmt->closeCursor();
	    return $retval;
    }

    /**
     * Retrieve the indexes for a table.
     */
    function indexDetail($tablename) {
        $sql = 'SHOW INDEX FROM '.$tablename.';';
        $stmt = self::queryReturnErrorInternal($sql);
        if ( $stmt->success ) {
            $retval= $stmt->fetchAll();
            if ( count($retval) == 0 ) $retval = false;
        } else {
            $retval = false;
        }
        $stmt->closeCursor();
	    return $retval;
    }

    function indexes($tablename) {
        $indexDetail = $this->indexDetail($tablename);
        $retval = array();
        if ( ! is_array($indexDetail) ) return $retval;
        foreach($indexDetail as $row) {
            $keyname = U::get($row, "Key_name");
            if ( ! is_string($keyname) ) continue;
            if ( in_array($keyname, $retval) ) continue;
            $retval[] = $keyname;
        }

        return $retval;
    }

    /**
     * Retrieve the metadata for a table.
     */
    function describe($tablename) {
        return $this->metadata($tablename);
    }

    /**
     * Retrieve the metadata for a column in a table.
     *
     * For the output format for MySQL, see:
     * https://dev.mysql.com/doc/refman/5.7/en/explain.html
     *
     * @param $fieldname The name of the column
     * @param $source Either an array of the column metadata or the name of the table
     *
     * @return mixed An array of the column metadata or null
     */
    function describeColumn($fieldname, $source) {
        if ( ! is_array($source) ) {
            if ( ! is_string($source) ) {
                throw new \Exception('Source must be an array of metadata or a table name');
            }
            $source = self::describe($source);
            if ( ! is_array($source) ) return null;
        }
        foreach( $source as $column ) {
            $name = U::get($column, "Field");
            if ( $fieldname == $name ) return $column;
        }
        return null;
    }

    /**
     * Check if a column is null
     *
     * @param $fieldname The name of the column
     * @param $source Either an array of the column metadata or the name of the table
     *
     * @return mixed Returns true / false if the columns exists and null if the column does not exist.
     */
    function columnIsNull($fieldname, $source)
    {
        $column = self::describeColumn($fieldname, $source);
        if ( ! $column ) throw new \Exception("Could not find $fieldname");
        return U::get($column, "Null") == "YES";
    }

    /**
     * Check if a column exists
     *
     * @param $fieldname The name of the column
     * @param $source Either an array of the column metadata or the name of the table
     *
     * @return boolean Returns true/false
     */
    function columnExists($fieldname, $source)
    {
        if ( is_string($source) ) {  // Demand table exists
            $check = self::describe($source);
            if ( ! $check ) throw new \Exception("Could not find $source");
            $source = $check;
        }
        $column = self::describeColumn($fieldname, $source);
        return is_array($column);
    }

    /**
     * Check if an index exists on a table
     *
     * @param string $indexname The name of the index to check
     * @param string $tablename The name of the table
     * @return bool True if the index exists, false otherwise
     */
    function indexExists($indexname, $tablename)
    {
        $indexes = $this->indexes($tablename);
        return in_array($indexname, $indexes);
    }

    /**
     * Insure that a column exists
     *
     * @param $table The name of the table like '{$CFG->dbprefix}lti_result'
     * @param $column The name of the column like 'grading_progress'
     * @param $type Desired type for the column like 'TINYINT(1) NOT NULL DEFAULT 0'
     *
     * @return mixed - Either true or a string with a message
     */
    function insureColumnExists($table, $column, $type)
    {
        if ( self::columnExists($column, $table ) ) return true;
        $sql= "ALTER TABLE {$CFG->dbprefix}$table ADD $column $type";
        $retval = "Adding column: ".$sql;
        $q = self::queryReturnError($sql);
        error_log($retval);
        return $retval;
    }

    /**
     * Get the column type
     *
     * @param $fieldname The name of the column
     * @param $source Either an array of the column metadata or the name of the table
     *
     * @return mixed Returns a string if the columns exists and null if the column does not exist.
     */
    function columnType($fieldname, $source)
    {
        $column = self::describeColumn($fieldname, $source);
        if ( ! $column ) throw new \Exception("Could not find $fieldname");
        $type = U::get($column, "Type");
        if ( ! $type ) return null;
        if ( strpos($type, '(') === false ) return $type;
        $matches = array();
        preg_match('/([a-z]+)\([0-9]+\)/', $type, $matches);
        if ( count($matches) == 2 ) return $matches[1];
        return null;
    }

    /**
     * Get the column length
     *
     * @param $fieldname The name of the column
     * @param $source Either an array of the column metadata or the name of the table
     *
     * @return mixed Returns an integer has an explicit length, 0 if the column has no length and null if the column does not exist.
     */
    function columnLength($fieldname, $source)
    {
        $column = self::describeColumn($fieldname, $source);
        if ( ! $column ) throw new \Exception("Could not find $fieldname");
        $type = U::get($column, "Type");
        if ( ! $type ) return null;
        if ( strpos($type, '(') === false ) return 0;
        $matches = array();
        preg_match('/[a-z]+\(([0-9]+)\)/', $type, $matches);
        if ( count($matches) == 2 ) return 0+$matches[1];
        return 0;
    }

    /**
     * Get the version number of the current connection
     *
     * $version = $PDOX->versionNumber();
     * $min = '5.6.0';
     * if ( version_compare($version, $min) >= 0) {
     *
     */
    // https://stackoverflow.com/questions/31788297/get-mysql-server-version-with-pdo
    function versionNumber()
    {
        $info = $this->serverVersion();
        if ( $info['version'] === '' ) return '0.0.0';
        return $info['version'];
    }

    /**
     * Check the current connection against a version
     *
     * if ( $PDOX->versionAtLeast('8.0.0') ) {
     */
    function versionAtLeast($min)
    {
        $version = $this->versionNumber();
        return (version_compare($version, $min) >= 0);
    }

    /**
     * Which database this connection is, and whether it is modern enough.
     *
     * @return array{raw: string, product: string, version: string, modern: bool, add_column: string}
     */
    function serverVersion()
    {
        $version = $this->query('select version()')->fetchColumn();
        return self::parseServerVersion($version);
    }

    /**
     * Parse a VERSION() string without opening a connection.
     *
     * product is mysql, mariadb, aurora, or unknown.
     * version is comparable as major.minor.patch. MariaDB's 5.5.5- compatibility
     * prefix is ignored. Aurora MySQL 3 with no MySQL patch (8.0.mysql_aurora.3.x)
     * is reported as 8.0.23, the oldest MySQL 8.0 that release is based on.
     * modern is MySQL or Aurora at 8.0.16 or newer, or MariaDB at 10.3.2 or newer.
     * add_column is instant or inplace when a nullable column can be added
     * without blocking writes. Empty means use a plain ALTER TABLE. That copy
     * can lock the table.
     *
     * @param mixed $version
     * @return array{raw: string, product: string, version: string, modern: bool, add_column: string}
     */
    public static function parseServerVersion($version)
    {
        $raw = trim((string) $version);
        $info = array(
            'raw' => $raw,
            'product' => 'unknown',
            'version' => '',
            'modern' => false,
            'add_column' => '',
        );
        if ( $raw === '' ) {
            return $info;
        }

        if ( stripos($raw, 'mariadb') !== false ) {
            $info['product'] = 'mariadb';
            if ( preg_match('/(\d+\.\d+\.\d+)-mariadb/i', $raw, $match) ) {
                $info['version'] = $match[1];
            } else if ( preg_match('/(\d+\.\d+\.\d+)/', $raw, $match) ) {
                $info['version'] = $match[1];
            }
            if ( $info['version'] !== '' && version_compare($info['version'], '10.3.2') >= 0 ) {
                $info['modern'] = true;
                $info['add_column'] = 'instant';
            }
            return $info;
        }

        if ( ! preg_match('/^(\d+)\.(\d+)(?:\.(\d+))?/', $raw, $match) ) {
            return $info;
        }
        $major = (int) $match[1];
        $minor = (int) $match[2];
        $patch = (isset($match[3]) && $match[3] !== '') ? (int) $match[3] : null;
        $aurora = stripos($raw, 'aurora') !== false;
        $info['product'] = $aurora ? 'aurora' : 'mysql';
        if ( $aurora && $major >= 8 && $patch === null ) {
            $info['version'] = '8.0.23';
        } else if ( $patch === null ) {
            $info['version'] = $major.'.'.$minor.'.0';
        } else {
            $info['version'] = $major.'.'.$minor.'.'.$patch;
        }
        $info['modern'] = version_compare($info['version'], '8.0.16') >= 0;

        if ( $major > 8 || ($major === 8 && $minor > 0) ) {
            $info['add_column'] = 'instant';
        } else if ( $major === 8 && $minor === 0 ) {
            if ( $patch !== null && $patch >= 12 ) {
                $info['add_column'] = 'instant';
            } else if ( $patch === null && $aurora ) {
                $info['add_column'] = 'instant';
            } else if ( $patch !== null ) {
                $info['add_column'] = 'inplace';
            }
        } else if ( $major === 5 && ($minor === 6 || $minor === 7) ) {
            $info['add_column'] = 'inplace';
        }
        return $info;
    }

    /**
     * getPDOXDriverName - Get the driver name
     */
    function getPDOXDriverName() {
        $name = $this->getAttribute(\PDO::ATTR_DRIVER_NAME);
        return $name;
    }

    /**
     * Return true if the current connection is MySQL
     */
    function isMySQL()
    {
        return self::getPDOXDriverName() == 'mysql';
    }

    /**
     * Return true if the current connection is PgSQL
     * @deprecated PostgreSQL support has been removed from Tsugi
     */
    function isPgSQL()
    {
        if ( self::getPDOXDriverName() == 'pgsql' ) {
            error_log('Fatal: PostgreSQL support has been removed from Tsugi. Refusing to run with a pgsql PDO driver.');
            die('Tsugi no longer supports PostgreSQL. Configure $CFG->pdo to use MySQL.');
        }
        return false;
    }

    /**
     * Return true if the current connection is SQLite
     * @deprecated SQLite support has been removed from Tsugi
     */
    function isSQLite()
    {
        if ( self::getPDOXDriverName() == 'sqlite' ) {
            error_log('Fatal: SQLite support has been removed from Tsugi. Refusing to run with a sqlite PDO driver.');
            die('Tsugi no longer supports SQLite. Configure $CFG->pdo to use MySQL.');
        }
        return false;
    }

    /**
     * Check if an SQL statement is an INSERT statement
     */
    function isInsertStatement($sql) {
        $table = self::getInsertTable($sql);
        return is_string($table);
    }

    /**
     * Check if an SQL statement is an INSERT and return the table name
     */
    function getInsertTable($sql)
    {
        $retval = false;
        $matches = array();
        preg_match('/\s*INSERT\s+INTO\s+[^\s]+\s+/i', $sql, $matches, PREG_OFFSET_CAPTURE);
        if ( count($matches) == 1 ) {
            $str = $matches[0][0];
            $pos = $matches[0][1];
            $pieces = (new PS($str))->split();
            $retval = $pieces[2];
        } else {
            $matches = array();
            preg_match('/\s*INSERT\s+IGNORE\s+INTO\s+[^\s]+\s+/i', $sql, $matches, PREG_OFFSET_CAPTURE);
            if ( count($matches) == 1 ) {
                $str = $matches[0][0];
                $pos = $matches[0][1];
                $pieces = (new PS($str))->split();
                $retval = $pieces[3];
            } else {
                $retval = false;
            }
        }
        return $retval;
    }


    /**
     * prepare - Override prepare() to capture the PDOX and LastInsertStatement (for INSERTs)
     *
     * We won't really have a statement until they run execute() but we tolerate that.
     */
    function prepare($statement, $options = NULL) : \PDOStatement|false {
        if ( $options === NULL ) {
            $stmt = parent::prepare($statement);
        } else {
            $stmt = parent::prepare($statement, $options);
        }
        // $stmt->PDOX = $this;
        if ( self::isInsertStatement($statement) ) {
            $this->PDOX_LastInsertStatement = $stmt;
        }
        return $stmt;
    }

    /**
     * addPDOXMeta - Add a meta entry for a table
     *
     * Usage:
     *     $PDOX->addPDOXMeta("{$p}lti_context", array("pk" => "context_id", "lk" => array("context_sha256", "key_id"))
     *     $PDOX->addPDOXMeta("{$p}lti_link", array("pk" => "link_id", "lk" => array("link_sha256", "context_id"))
     */
    function addPDOXMeta($table, $meta) {
        $this->PDOX_MetaEntries[$table] = $meta;
    }

    /**
     * getPDOXMeta - Extract and parse the PDOX Metadata comment from a query or entries
     *
     * Space added between the slash and star below because this documentation is in a comment :)
     *
     * INSERT INTO lti_context / *PDOX pk: context_id lk: context_sha256,key_id * /
     *
     * The syntax is very picky:
     *
     * A space is required after the colon but no space is allowed before the colon.
     * There must be a space after the comment start and comment end.
     * There cannot be a space after the comma when there is more than one logical key.
     *
     * A default for this metadata can be stored for a table by calling $PDOX->addPDOXMeta();
     * If a comment is included it overrides any stored default.
     */
    function getPDOXMeta($sql, $table) {

        // Comment overrides meta table entry
        preg_match('/\s*\/\*PDOX\s+[^*]*\s+\*\/\s+/i', $sql, $matches, PREG_OFFSET_CAPTURE);
        if ( count($matches) < 1 ) {
            if ( isset($this->PDOX_MetaEntries) && is_array($this->PDOX_MetaEntries) ) {
                $meta = U::get($this->PDOX_MetaEntries, $table);
                if ( is_array($meta) ) {
                    $meta['table'] = $table;
                    return $meta;
                }
            }
            return false;
        }
        $str = $matches[0][0];
        $pos = $matches[0][1];
        $pieces = (new PS($str))->split();

        $pk = False;
        $lk = False;
        for($i=0;$i<(count($pieces)-1); $i++) {
            $piece = $pieces[$i];
            if ( $piece == 'pk:' ) $pk = $pieces[$i+1];
            if ( $piece == 'lk:' ) {
                $lkstr =  $pieces[$i+1];
                $lk =  (new PS($lkstr))->split(',');
            }
        }
        if ( $pk && $lk ) {
            return array('table' => $table, 'pk' => $pk, 'lk' => $lk);
        }
        return false;
    }

    /**
     * upsertGetPKReturnError - Insert or update a record and return the lastInsertID
     *
     * Uses MySQL INSERT ... ON DUPLICATE KEY UPDATE syntax with LAST_INSERT_ID() trick
     * to get the primary key whether the INSERT works or the UPDATE clause is triggered.
     *
     * @param $sql The SQL to execute in a string.
     * @param $arr An optional array of the substitition values if needed by the query
     * @param $error_log Indicates whether or not errors are to be logged. Default is True.
     * @return \PDOStatement  This is either the real PDOStatement from the prepare() call
     * or a stdClass mocked to have error indications as in queryReturnError().
     *
     * Usage (# are actually slashes - C comment style):
     *
     *     $sql = "INSERT INTO {$p}lti_membership
     *         #*PDOX pk: membership_id lk: context_id,user_id *#
     *         ( context_id, user_id, role, created_at, updated_at ) VALUES
     *         ( :context_id, :user_id, :role, NOW(), NOW() )
     *         ON DUPLICATE KEY UPDATE updated_at = NOW();";
     *     $PDOX->upsertGetPKReturnError($sql, array(
     *         ':context_id' => $row['context_id'],
     *         ':user_id' => $row['user_id'],
     *         ':role' => $post['role']));
     *
     * References:
     *
     *     https://www.php.net/manual/en/pdo.lastinsertid.php#102614
     *     https://dev.mysql.com/doc/refman/5.6/en/insert-on-duplicate.html
     */
    function upsertGetPKReturnError($sql, $values, $error_log=TRUE)
    {
        if ( stripos($sql, "RETURNING") !== false ) {
            error_log('$PDOX->upsertGetPKReturnError() RETURNING is a non-portable construct'."\n".$sql);
            return self::queryReturnErrorInternal($sql, $values, $error_log);
        }

        if ( stripos($sql, "LAST_INSERT_ID") !== false ) {
            // Already has LAST_INSERT_ID, use as-is
            return self::queryReturnErrorInternal($sql, $values, $error_log);
        }

        $table = self::getInsertTable($sql);
        if ( !is_string($table) ) return self::queryReturnErrorInternal($sql, $values, $error_log);

        // Construct the meta data from the query
        $meta = self::getPDOXMeta($sql, $table);
        if ( ! is_array($meta) ) return self::queryReturnErrorInternal($sql, $values, $error_log);

        // Split the query into before and after the on DUPLICATE KEY clause
        $matches = array();
        preg_match('/ON\s+DUPLICATE\s+KEY\s+UPDATE\s+/i', $sql, $matches, PREG_OFFSET_CAPTURE);
        $sql_update = false;
        if ( count($matches) == 1 ) {
            $str = $matches[0][0];
            $pos = $matches[0][1];
            $len = strlen($str);
            $sql_update = substr($sql, $pos+$len);
            $sql = substr($sql,0,$pos);
        }

        // MySQL implementation using LAST_INSERT_ID() trick
        $pk = U::get($meta, 'pk');
        // If this table has no primary key - there is no need to handle lastInsertId()
        if ( $pk == 'none') {
            $retval = self::queryReturnErrorInternal($sql, $values);
            return $retval;
        }
        $newsql = $sql .  "\nON DUPLICATE KEY UPDATE\n" .
            "\n".$this->PDOX_upsert_marker." $pk=LAST_INSERT_ID($pk)";
        if ( is_string($sql_update) ) $newsql = $newsql . ",\n" . $sql_update;
        $retval = self::queryReturnErrorInternal($newsql, $values);
        return $retval;
    }

    /**
     * lastInsertId - Override to use parent implementation
     */
    function lastInsertId($seqname = NULL) : string|false {
        return parent::lastInsertId($seqname);
    }

    /** limitVars - Filter out substitution variables that are not needed
     * @param $sql The SQL to execute in a string.
     * @param $arr An optional array of the substitition values if needed by the query
     * @return An array of the variables that actually can be found in the SQL.
     */
    public static function limitVars($sql, $vars) {
        $retval = array();
        $parts = preg_split('/\s+/', str_replace(array('(',')'),array(' ',' '), $sql));
        foreach($parts as $part) {
            if ( strpos($part,':') !== 0 ) continue;
            if ( ! U::get($vars, $part) ) continue;
            $retval[$part] = U::get($vars, $part);
        }
        return $retval;
    }

    /** 
     *
     */
    public static function timeFromMySQLTimeStamp(string $datetime) {
        return strtotime($datetime);
    }

    /** 
     *
     */
    public static function timeToMySQLTimeStamp(int $when) {
        return date("Y-m-d H:i:s",$when);
    }

    /**
     * Create a display version of SQL with actual values substituted for placeholders
     * This is for display/debugging purposes only - the actual query should use parameterized queries
     * 
     * @param string $sql SQL query with placeholders
     * @param array $params Parameters array (e.g., array(':UID' => 123, ':DAYS' => 180))
     * @return string SQL with values substituted
     */
    public static function sqlDisplay($sql, $params) {
        $display = $sql;
        // Sort keys by length (longest first) to avoid partial replacements
        // e.g., :DAYS2 should be replaced before :DAYS
        $keys = array_keys($params);
        usort($keys, function($a, $b) {
            return strlen($b) - strlen($a);
        });
        
        foreach ($keys as $key) {
            $value = $params[$key];
            // Replace placeholder with actual value
            // For numeric values, use as-is; for strings, add quotes
            // Handle null values explicitly
            if ($value === null) {
                $display = str_replace($key, 'NULL', $display);
            } else if (is_numeric($value)) {
                $display = str_replace($key, (string)$value, $display);
            } else {
                $display = str_replace($key, "'" . htmlspecialchars($value, ENT_QUOTES) . "'", $display);
            }
        }
        return $display;
    }

}
