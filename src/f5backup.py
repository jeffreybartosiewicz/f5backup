#!/usr/bin/env python3

import logging
import sqlite3
import sys
import time
import traceback
import argparse
import lib.logsimple as logsimple
import lib.f5backup_lib as f5backup_lib
import lib.cert_rec as cert_rec
import lib.certmail as certmail
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent
DB_FILE = BASE_DIR / "db" / "main.db"
LOG_FILE = BASE_DIR / "log" / "backupd.log"

#sys.path.append('%s/lib' % sys.path[0])

class BackupError(RuntimeError):
    """Raised when the scheduled backup process cannot complete."""


def configure_logging() -> logging.Logger:
    """
    Configure logging for both the systemd journal and the legacy log file.

    The StreamHandler writes to stdout, which systemd captures in journald.
    """
    logger = logging.getLogger("f5backup")
    logger.setLevel(logging.DEBUG)

    formatter = logging.Formatter(
        "%(asctime)s %(levelname)s %(name)s: %(message)s"
    )

    stream_handler = logging.StreamHandler(sys.stdout)
    stream_handler.setFormatter(formatter)
    logger.addHandler(stream_handler)

    try:
        LOG_FILE.parent.mkdir(parents=True, exist_ok=True)

        file_handler = logging.FileHandler(LOG_FILE)
        file_handler.setFormatter(formatter)
        logger.addHandler(file_handler)
    except OSError as exc:
        logger.warning("Unable to open legacy log file %s: %s", LOG_FILE, exc)

    return logger


def get_database_connection() -> sqlite3.Connection:
    """Open the F5 backup configuration database."""
    return sqlite3.connect(DB_FILE, timeout=30)


def get_log_level(name: str) -> str:
    """Read the configured logging level for the given name."""
    with get_database_connection() as database:
        row = database.execute(
            """
            SELECT LEVEL
            FROM LOGGING
            WHERE NAME = ?
            """,
            (name,)
        ).fetchone()

    if row is None:
        return "INFO"

    return str(row[0]).upper()


def get_backup_time() -> int:
    """
    Return the configured backup time as minutes after midnight.

    For example:
        0    = 12:00 AM
        60   = 1:00 AM
        1020 = 5:00 PM
    """
    with get_database_connection() as database:
        row = database.execute(
            """
            SELECT VALUE
            FROM BACKUP_SETTINGS_INT
            WHERE NAME = 'BACKUP_TIME'
            """
        ).fetchone()

    if row is None:
        raise BackupError("BACKUP_TIME is not configured in the database")

    backup_time = int(row[0])

    if not 0 <= backup_time <= 1439:
        raise BackupError(
            f"Invalid BACKUP_TIME value {backup_time}; "
            "expected a value from 0 through 1439"
        )

    return backup_time


def get_email_settings() -> dict[str, int]:
    """Read certificate report email settings."""
    with get_database_connection() as database:
        row = database.execute(
            """
            SELECT SEND_REPORT, DAILY, ON_DAY
            FROM EMAIL
            WHERE ID = 0
            """
        ).fetchone()

    if row is None:
        raise BackupError("Email settings row ID 0 does not exist")

    send, daily, on_day = row

    return {
        "send": int(send),
        "daily": int(daily),
        "on_day": int(on_day),
    }


def is_backup_time(now: time.struct_time | None = None) -> bool:
    """Determine whether the current minute is the configured backup minute."""
    if now is None:
        now = time.localtime()

    current_minute = (now.tm_hour * 60) + now.tm_min
    configured_minute = get_backup_time()

    return current_minute == configured_minute


def run_certificate_reconciliation(log: logsimple.LogSimple) -> None:
    """Reconcile certificates after a successful backup."""
    log.info("Starting certificate reconciliation")

    reconcile = cert_rec.CertReconcile(log)
    reconcile.prepare()
    reconcile.reconcile()

    log.info("Certificate reconciliation completed")


def send_certificate_report(log: logsimple.LogSimple) -> None:
    """Send the certificate report when enabled and scheduled."""
    settings = get_email_settings()

    if not settings["send"]:
        log.info("Certificate email reports are disabled")
        return

    today = time.localtime().tm_wday

    if not settings["daily"] and settings["on_day"] != today:
        log.info("No certificate report is scheduled for today")
        return

    log.info("Preparing certificate report")

    report = certmail.CertReport(log)
    report.prepare()
    report.send()

    log.info("Certificate report sent")


def run_backup() -> None:
    """Execute the complete scheduled backup workflow."""

    date = time.strftime('%Y-%m-%d',time.localtime()) 
    
    # Open new log file. Quit if permission denied.
    try:
        logfile = '%s/log/%s-backup.log' % (sys.path[0],date)
        print("sys path3: ",sys.path[0])
        print("logfile: ",logfile)
        log = logsimple.LogSimple(logfile,max_files=5)
        log.setlevel('DEBUG')
        log.info('---------- Starting backup job. ----------')
    except:
        e = sys.exc_info()[1]
        raise BackupError('Unable to open logfile %s' % e)

    try:
        log.info('Set log level from DB')
        loglevel = get_log_level('BACKUPJOB')
        #numeric_level = getattr(logging, configured_level, logging.INFO)
        #logger.setLevel(numeric_level)
        log.setlevel( loglevel )
        log.info('Log Level set to %s.' % loglevel )
        log.info("Starting F5 backup job")
        f5backup_lib.main(args, log)

    except f5backup_lib.BackupError as exc:
        raise BackupError(f"F5 backup job failed: {exc}") from exc

    log.info("F5 backup job completed")

    try:
        run_certificate_reconciliation(log)
    except Exception as exc:
        raise BackupError(
            f"Certificate reconciliation failed: {exc}"
        ) from exc

    try:
        send_certificate_report(log)
    except Exception as exc:
        raise BackupError(
            f"Certificate report processing failed: {exc}"
        ) from exc


def main(args) -> int:
    logger = configure_logging()

    try:
        configured_level = get_log_level('BACKUPD')
        numeric_level = getattr(logging, configured_level, logging.INFO)
        logger.setLevel(numeric_level)

        logger.debug("Configured logging level is %s", configured_level)

        if (args.force):
            logger.debug("Force flag used, Running backup now")
            run_backup()
            return 0

        if args.device:
            logger.debug("Device specified: %s, Running Backup Now", args.device)
            run_backup()
            return 0

        if not is_backup_time():
            logger.debug("It is not the configured backup time")
            return 0

        run_backup()
        return 0

    except Exception:
        logger.critical(
            "The F5 backup process failed:\n%s",
            traceback.format_exc(),
        )
        return 1


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--force", "-f",action="store_true",help="run backup now")
    parser.add_argument("--device", "-d", help="Specify the device to backup")
    args = parser.parse_args()
    sys.exit(main(args))
