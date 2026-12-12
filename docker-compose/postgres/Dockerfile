FROM postgres:18
RUN localedef -i de_DE -c -f UTF-8 -A /usr/share/locale/locale.alias de_DE.UTF-8
ENV LANG de_DE.utf8
#COPY initvsdb.sh /docker-entrypoint-initdb.d/
#die folgenden beiden Zeilen verlegt nach initvsdb.sh
#RUN createdb vsdb -U postgres
#RUN pg_restore -d vsdb /vetsoft/install-docs/vs_office_database/aktuell/vsdemo-aktuell.dmp -U postgres
