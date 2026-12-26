#!/bin/bash
# MySQL's entrypoint may source this file or run it as a separate process.
(
    set -eu
    : "${MYSQL_RW_PASSWORD:?}" "${MYSQL_RO_PASSWORD:?}" "${MYSQL_ROOT_PASSWORD:?}"
    for name in "$MYSQL_RW_USER" "$MYSQL_RO_USER"; do
        if [[ ! "$name" =~ ^[a-zA-Z0-9_]{1,32}$ || "$name" == root ]]; then
            echo "Invalid MySQL application username" >&2
            exit 1
        fi
    done
    if [[ "$MYSQL_RW_USER" == "$MYSQL_RO_USER" ]]; then
        echo "MySQL application usernames must be distinct" >&2
        exit 1
    fi

    # With backslash escapes disabled, doubling apostrophes quotes the literal.
    rw_password=${MYSQL_RW_PASSWORD//\'/\'\'}
    ro_password=${MYSQL_RO_PASSWORD//\'/\'\'}
    MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql --protocol=socket --user=root --binary-mode --default-character-set=utf8mb4 <<SQL
SET SESSION sql_mode = 'NO_BACKSLASH_ESCAPES';
-- Stage locked accounts on localhost so configured names can even swap places.
RENAME USER 'app_rw'@'%' TO '$MYSQL_RW_USER'@'localhost',
            'ai_readonly'@'%' TO '$MYSQL_RO_USER'@'localhost';
RENAME USER '$MYSQL_RW_USER'@'localhost' TO '$MYSQL_RW_USER'@'%',
            '$MYSQL_RO_USER'@'localhost' TO '$MYSQL_RO_USER'@'%';
ALTER USER '$MYSQL_RW_USER'@'%' IDENTIFIED BY '$rw_password' ACCOUNT UNLOCK;
ALTER USER '$MYSQL_RO_USER'@'%' IDENTIFIED BY '$ro_password' ACCOUNT UNLOCK;
SQL
)
