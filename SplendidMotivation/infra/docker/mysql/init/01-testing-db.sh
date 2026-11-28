#!/bin/bash
# A base "splendid" e o utilizador da app são criados pela própria imagem do MySQL
# (MYSQL_DATABASE / MYSQL_USER). Aqui cria-se só a base dos testes PHPUnit,
# com permissões para o mesmo utilizador.
# Corre apenas na primeira inicialização do volume mysql-data.
# (sem "set -u": o entrypoint do MySQL faz source deste ficheiro)
set -e

mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${MYSQL_DATABASE}_testing\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON \`${MYSQL_DATABASE}_testing\`.* TO '${MYSQL_USER}'@'%';
FLUSH PRIVILEGES;
SQL
