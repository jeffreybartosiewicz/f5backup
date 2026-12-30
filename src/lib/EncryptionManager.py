import sys
import os
from cryptography.fernet import Fernet
from cryptography.fernet import InvalidToken

class EncryptionManager:
    def __init__(self, master_key_path=f"{sys.path[0]}/.keystore/backup.key"):
        self.master_key_path = master_key_path
        self._fernet = None
        self._initialize_master_key()

    def _initialize_master_key(self):
        try:
            master_key = self._read_master_key()
            self._fernet = Fernet(master_key)
        except Exception as e:
            raise RuntimeError(f"Failed to initialize master key: {e}") from e

    def _read_master_key(self):
        with open(self.master_key_path, "rb") as keyfile:
            return keyfile.read().strip()

    def encrypt(self, plaintext):
        return self._fernet.encrypt(plaintext.encode()).decode()

    def decrypt(self, ciphertext):
        try:
            return self._fernet.decrypt(ciphertext.encode()).decode('utf-8')
        except InvalidToken as exc:
            raise RuntimeError("Unable to decrypt stored credential. Password may need to be re-entered.") from exc

    @staticmethod
    def generate_key(master_key_path):
        key = Fernet.generate_key()
        try:
            fd = os.open(master_key_path, os.O_WRONLY | os.O_CREAT | os.O_EXCL, 0o600)
            with os.fdopen(fd, "wb") as keyfile:
                keyfile.write(key)

        except FileExistsError as e:
            raise FileExistsError(
                        f"Master key already exists at {master_key_path}. "
                        "Overwriting an existing master key is not permitted."
                    ) from e
