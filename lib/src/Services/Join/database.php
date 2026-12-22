<?php

if ( ! isset($CFG) ) exit;

// One join PIN per course. The token is the public URL key. The PIN is
// shown to the instructor so they can read it to the class. expires_at
// is never more than a week out; the instructor extends it.

$DATABASE_INSTALL = array(
array( "{$CFG->dbprefix}lti_course_join",
"create table {$CFG->dbprefix}lti_course_join (
    join_id             INTEGER NOT NULL AUTO_INCREMENT,
    context_id          INTEGER NOT NULL,
    token               CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    pin                 VARCHAR(32) NOT NULL,
    expires_at          TIMESTAMP NOT NULL,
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
    return $oldversion;
};
