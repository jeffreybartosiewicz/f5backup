#!/usr/bin/env python

"""
F5 BIG-IP iControl REST API interface.

Provides authentication, system information, configuration change
tracking, UCS backup management, failover status, and certificate
retrieval for F5Backup.
"""

from urllib import response
from cryptography import x509
from cryptography.x509.oid import NameOID
import json
import requests


class iControlREST:
    """Interface for communication with an F5 BIG-IP device."""

    def __init__(self, host, username, password, verify_ssl=True, timeout=30):
        """Initialize the device connection parameters."""
        self.host = host
        self.username = username
        self.password = password
        self.base_url = f"https://{host}"
        self.verify_ssl = verify_ssl
        self.timeout = timeout
        self.session = requests.Session()
        self.session.verify = self.verify_ssl
        self.token = None

        try:
            self.connect()
        except Exception:
            self.session.close()
            raise

    # ==============================================================
    # Authentication and Session Management
    # ==============================================================

    def connect(self):
        """Authenticate and establish an iControl REST session."""
        if self.token is not None:
            return

        payload = {
            "username": self.username,
            "password": self.password,
            "loginProviderName": "tmos"
        }

        response = self._post(
            "/mgmt/shared/authn/login",
            json=payload
        )

        self.token = response.json()["token"]["token"]

        self.session.headers.update({
            "X-F5-Auth-Token": self.token
        })

    def disconnect(self):
        """Revoke the authentication token and close the session."""
        try:
            if self.token is not None:
                self._delete(
                    f"/mgmt/shared/authz/tokens/{self.token}"
                )
        finally:
            self.token = None
            self.session.headers.pop("X-F5-Auth-Token", None)
            self.session.close()

    # ==============================================================
    # Internal HTTP Request Handling
    # ==============================================================

    def _request(self, method, endpoint, **kwargs):
        """Execute an HTTP request against the F5 device."""
    
        url = f"{self.base_url}{endpoint}"
    
        kwargs.setdefault("timeout", self.timeout)
    
        response = self.session.request(
            method=method,
            url=url,
            **kwargs
        )

        response.raise_for_status()
        return response

    def _get(self, endpoint, **kwargs):
        """Execute an HTTP GET request."""
        if not endpoint.startswith("/"): endpoint = f"/{endpoint}"
        try:
            return self._request("GET", endpoint, **kwargs)
        except requests.exceptions.HTTPError as e:
            if e.response.status_code == 401 and json.loads(e.response.text)['message'] == "X-F5-Auth-Token has expired.":
                self.token = None
                self.connect()
                return self._get(endpoint, **kwargs)
            status_code = e.response.status_code  # e.g., 401 or 407
            reason = e.response.reason            # e.g., 'Unauthorized'
            body = e.response.text                # Server's specific error message
            print(f"HTTPError - Status Code: {status_code}, Reason: {reason}, Body: {body}")
            raise RuntimeError(f"GET request failed: {e}") from e


    def _post(self, endpoint, **kwargs):
        """Execute an HTTP POST request."""
        if not endpoint.startswith("/"): endpoint = f"/{endpoint}"
        return self._request("POST", endpoint, **kwargs)


    def _delete(self, endpoint, **kwargs):
        """Execute an HTTP DELETE request."""
        if not endpoint.startswith("/"): endpoint = f"/{endpoint}"
        return self._request("DELETE", endpoint, **kwargs)

    def _get_collection(self, endpoint, **kwargs):
        """Retrieve a complete REST collection, including pagination."""
        raise NotImplementedError

    def _download_file(self, endpoint, destination):
        """Download a file using the F5 REST file-transfer mechanism."""
        raise NotImplementedError

    # ==============================================================
    # Internal Helpers
    # ==============================================================

    def _parse_stats(self, entries):
        """Extract description fields from nested F5 statistics."""

        data = {}

        for item in entries.values():
            inner_entries = item.get("nestedStats", {}).get("entries", {})

            data.update({
                key: val.get("description")
                for key, val in inner_entries.items()
            })

        return data

    def _parse_dn(self, dn):
        """Parse an X.509 distinguished name into a dictionary."""
        return {
            attr.rfc4514_attribute_name: attr.value
            for attr in x509.Name.from_rfc4514_string(
                dn,
                attr_name_overrides={"emailAddress": NameOID.EMAIL_ADDRESS}
            )
        }

    # ==============================================================
    # System Information
    # ==============================================================

    def get_system_info(self):
        """
        Retrieve device hardware and software information.

        Information includes:
            - Model / Platform
            - Hostname
            - Product Category
            - Serial Number
            - Software Version
            - Build
            - Installation Volume
        """

        # Retrieve software version information
        version_entries = self._get(
            "/mgmt/tm/sys/version"
        ).json().get("entries", {})

        version_data = self._parse_stats(version_entries)

        # Retrieve hardware information
        hardware_entries = self._get(
            "/mgmt/tm/sys/hardware"
        ).json().get("entries", {})

        sys_info_entries = (
            hardware_entries
            .get("https://localhost/mgmt/tm/sys/hardware/system-info", {})
            .get("nestedStats", {})
            .get("entries", {})
        )

        platform_entries = (
            hardware_entries
            .get("https://localhost/mgmt/tm/sys/hardware/platform", {})
            .get("nestedStats", {})
            .get("entries", {})
        )

        sys_info_data = self._parse_stats(sys_info_entries)
        platform_data = self._parse_stats(platform_entries)

        # Retrieve active installation volume
        volume_data = self._get(
            "/mgmt/tm/sys/software/volume"
        ).json()

        partition = next(
            (
                item.get("name")
                for item in volume_data.get("items", [])
                if item.get("active")
            ),
            None
        )

        # Retrieve global system settings
        settings_data = self._get(
            "/mgmt/tm/sys/global-settings"
        ).json()

        # Return normalized system information
        return {
            "version": version_data.get("Version"),
            "build": version_data.get("Build"),
            "model": sys_info_data.get("platform"),
            "hostname": settings_data.get("hostname"),
            "type": platform_data.get("marketingName"),
            "serial": sys_info_data.get("bigipChassisSerialNum"),
            "partition": partition
        }

    # ==============================================================
    # Configuration Change Tracking
    # ==============================================================

    def get_config_change_id(self):
        """
        Retrieve the local configuration change identifier.

        Intended to replace the legacy SOAP API call for
        Configsync.LocalConfigTime.
        """
        return int(self._get("/mgmt/tm/sys/db/configsync.localconfigtime").json()["value"])
    
    # ==============================================================
    # UCS Backup Management
    # ==============================================================

    def create_ucs(self, filename="configbackup.ucs"):
        """Create a full UCS configuration backup on the device."""
        raise NotImplementedError

    def download_ucs(self, destination, filename="configbackup.ucs"):
        """Download a UCS backup to the local filesystem."""
        raise NotImplementedError

    def delete_ucs(self, filename="configbackup.ucs"):
        """Delete a UCS backup from the remote device."""
        raise NotImplementedError

    # ==============================================================
    # High Availability
    # ==============================================================

    #def get_failover_status(self):
    #    """
    #    Retrieve device high-availability information.

    #    Information includes:
    #        - Whether failover is configured
    #        - Current device failover state
    #    """
    #    raise NotImplementedError

    # ==============================================================
    # Certificate Management
    # ==============================================================

    def get_certificates(self):
        """
        Retrieve certificate metadata across accessible partitions.

        Information includes:
            - Certificate name and full path
            - Issuer
            - Expiration
            - Serial number
            - Key size
            - Subject country
            - Subject state
            - Subject locality
            - Subject organization
            - Subject organizational unit
            - Subject common name
        """

        certs = self._get("/mgmt/tm/sys/file/ssl-cert").json()["items"]
        #Create list of certs for DB
        certlist = []
        for i in certs:
            subject = self._parse_dn(i['subject'])
            issuer = self._parse_dn(i['issuer'])
            certlist.append(
                (i['fullPath'], 
                issuer['CN'] if 'CN' in issuer else '',
                i['expirationDate'],
                i['serialNumber'],
                i['certificateKeySize'],
                subject['C'] if 'C' in subject else '',
                subject['ST'] if 'ST' in subject else '',
                subject['L'] if 'L' in subject else '',
                subject['O'] if 'O' in subject else '',
                subject['OU'] if 'OU' in subject else '',
                subject['CN'] if 'CN' in subject else '')
            )

        return certlist
