#!/usr/bin/env bash

# Roda só na primeira inicialização do volume. Cria o banco "testing" usado pela suíte,
# mesmo padrão do Laravel Sail. "testing%" cobre também os bancos do modo --parallel.
mysql --user=root --password="$MYSQL_ROOT_PASSWORD" <<-EOSQL
    CREATE DATABASE IF NOT EXISTS testing;
    GRANT ALL PRIVILEGES ON \`testing%\`.* TO '$MYSQL_USER'@'%';
EOSQL
