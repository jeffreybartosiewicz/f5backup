"""
Provides a reusable SMTP email delivery class for F5Backup.

Supports plain text and HTML messages, custom message headers,
file attachments, STARTTLS, and SMTP authentication.

Email configuration and message content are supplied by the calling
application. This module does not perform database access, credential
decryption, or report generation.
"""

import smtplib
import sys
from email.utils import formataddr
from email.message import EmailMessage
from pathlib import Path
import mimetypes


class EmailManager:
    """
    Manages SMTP email delivery for application reports and notifications.
    """

    def __init__(self, log):
        """
        Initialize the email manager.

        Args:
            log: Application logging object from logsimple.
        """
        self.log = log

    def send(self, email_settings, header, body, files=None):
        """
        Build and send an email message using the supplied SMTP settings.

        Args:
            email_settings (dict): Email configuration containing:
                sender (str): Sender email address.
                recipients (str): Semicolon-separated recipient addresses.
                server (str): SMTP server hostname or IP address.
                port (int): SMTP server port.
                tls (bool): Enable STARTTLS.
                login (bool): Enable SMTP authentication.
                login_user (str): SMTP authentication username.
                login_pass (str): Decrypted SMTP authentication password.
                subtype (str, optional): Message content subtype.
                    Defaults to 'plain'. Use 'html' for HTML messages.

            header (dict | None): Additional email headers, such as
                Subject and Reply-To. From and To are generated from
                email_settings and should not be duplicated here.

            body (str): Email message content.

            files (list | None): Optional list of file paths to attach
                to the message.

        Notes:
            SMTP credentials must be decrypted before calling this method.
            Attachment content types are determined automatically from
            their filenames.

            Established SMTP connections are closed regardless of
            whether message delivery succeeds or fails.

        Raises:
            Exceptions encountered during message construction,
            attachment processing, SMTP connection, authentication,
            or delivery propagate to the calling application.
        """

        # Build the email message
        msg = EmailMessage()
        msg['From'] = formataddr((
            email_settings.get('sender_title', ''),
            email_settings['sender']
        ))
        msg['To'] = email_settings['recipients'].replace(';', ',')
        msg.set_content(
            body,
            subtype=email_settings.get('msg_subtype', 'plain'),
        )

        # Add custom message headers
        if header:
            for name, value in header.items():
                msg.add_header(name, value)

        # Add optional file attachments
        if files:
            for filename in files:
                path = Path(filename)

                # Determine MIME content type
                content_type, _ = mimetypes.guess_type(path.name)
                if content_type is None:
                    content_type = 'application/octet-stream'

                maintype, subtype = content_type.split('/', 1)

                msg.add_attachment(
                    path.read_bytes(),
                    maintype=maintype,
                    subtype=subtype,
                    filename=path.name
                )

        # Connect to SMTP server
        self.log.debug('Email send, connecting to email server')
        email = smtplib.SMTP(
            email_settings['server'],
            email_settings['port'],
            timeout=email_settings.get('timeout', 30)
        )

        try:
            # Negotiate STARTTLS if enabled
            if email_settings['tls']:
                self.log.debug('Email send, attempting STARTTLS.')
                email.starttls()

            # Authenticate if enabled
            if email_settings['login']:
                self.log.debug('Email send, attempting to authenticate.')
                email.login(
                    email_settings['login_user'],
                    email_settings['login_pass']
                )

            # Send message using explicit SMTP envelope addresses
            self.log.info('Sending email report.')
            email.send_message(
                msg,
                from_addr=email_settings['sender'],
                to_addrs=email_settings['recipients'].split(';')
            )


            # Close SMTP connection
            self.log.debug('Email send, closing connection.')
            email.quit()

        finally:
            email.close()
