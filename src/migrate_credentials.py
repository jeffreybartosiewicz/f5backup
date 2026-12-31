import sqlite3 as sq
from pathlib import Path

import m2secret
from lib.EncryptionManager import EncryptionManager


BASE_DIR = Path(__file__).resolve().parent
DB_FILE = BASE_DIR / 'db/main.db'
KEYSTORE_DIR = BASE_DIR / '.keystore'


def migrate_password(password, cryptokey, encryption):
    if not password:
        return password
    secret = m2secret.Secret()
    secret.deserialize(password)
    return encryption.encrypt(secret.decrypt(cryptokey).decode())


def main():
    encryption = EncryptionManager(str(KEYSTORE_DIR / 'backup.key'))

    with open(KEYSTORE_DIR / 'backup.key.legacy', 'r') as psfile:
        cryptokey = psfile.readline().rstrip()

    db = sq.connect(DB_FILE)
    db.row_factory = sq.Row

    try:
        db.execute('BEGIN IMMEDIATE')
        # Migrate shared backup credentials
        raw_creds = db.execute('SELECT PASS FROM BACKUP_USER WHERE ID = 0').fetchone()

        if raw_creds is None:
            raise RuntimeError('Legacy backup account not found.')

        encrypted_pw = migrate_password(raw_creds['PASS'], cryptokey, encryption)

        db.execute('UPDATE DEVICES SET PASSWD = ?', (encrypted_pw,))

        # Migrate authentication credentials
        bind = db.execute('SELECT AUTHHASH FROM AUTH WHERE ID = 0').fetchone()

        if bind is not None:
            encrypted_pw = migrate_password(bind['AUTHHASH'], cryptokey, encryption)
            db.execute('UPDATE AUTH SET AUTHHASH = ? WHERE ID = 0',(encrypted_pw,))

        # Migrate email credentials
        mail = db.execute('SELECT LOGIN_PASS FROM EMAIL WHERE ID = 0').fetchone()

        if mail is not None:
            encrypted_pw = migrate_password(mail['LOGIN_PASS'], cryptokey, encryption)
            db.execute('UPDATE EMAIL SET LOGIN_PASS = ? WHERE ID = 0',(encrypted_pw,))

        db.commit()
        print('Database and credential migration completed.')

    except Exception:
        db.rollback()
        raise

    finally:
        db.close()


if __name__ == '__main__':
    main()
