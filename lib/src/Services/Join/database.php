<?php

if ( ! isset($CFG) ) exit;

// One join PIN per course. The token is the public URL key. The PIN is
// shown to the instructor so they can read it to the class. expires_at
// is never more than a week out; the instructor extends it. enabled
// turns joining off immediately and back on without changing the PIN.

$DATABASE_INSTALL = array(
array( "{$CFG->dbprefix}lti_course_join",
"create table {$CFG->dbprefix}lti_course_join (
    join_id             INTEGER NOT NULL AUTO_INCREMENT,
    context_id          INTEGER NOT NULL,
    token               CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    pin                 VARCHAR(32) NOT NULL,
    expires_at          TIMESTAMP NOT NULL,
    enabled             TINYINT(1) NOT NULL DEFAULT 0,
    created_at          TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP NULL,

    CONSTRAINT `{$CFG->dbprefix}lti_course_join_pk` PRIMARY KEY (join_id),
    CONSTRAINT `{$CFG->dbprefix}lti_course_join_context` UNIQUE (`context_id`),
    CONSTRAINT `{$CFG->dbprefix}lti_course_join_token` UNIQUE (`token`),

    CONSTRAINT `{$CFG->dbprefix}lti_course_join_ibfk_1`
        FOREIGN KEY (`context_id`)
        REFERENCES `{$CFG->dbprefix}lti_context` (`context_id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET=utf8;")
);

$DATABASE_UNINSTALL = array(
"drop table if exists {$CFG->dbprefix}lti_course_join"
);

$DATABASE_UPGRADE = function($oldversion) {
    global $CFG, $PDOX;

    $table = $CFG->dbprefix.'lti_course_join';
    if ( $PDOX->metadata($table) !== false && $PDOX->columnExists('enabled', $table) === false ) {
        // Existing rows keep the open/closed state they already had from expiry.
        $sql = "ALTER TABLE {$table} ADD enabled TINYINT(1) NOT NULL DEFAULT 1";
        echo("Upgrading: ".$sql."<br/>\n");
        error_log("Upgrading: ".$sql);
        $PDOX->queryReturnError($sql);
    }

    return $oldversion;
};
