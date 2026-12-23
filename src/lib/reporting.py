'''
This library contains a single class that creates an email report for
expired certificates.

To use this class -
report = reporting.Reports(log) - initialize report
   @param log: The logging object from logsimple

report.prepare() - Prepare the report for sending
report.send() - Send the report
'''
import time
import sys
import sqlite3 as sq
from lib.EncryptionManager import EncryptionManager
from lib.email_manager import EmailManager

class Reports(object):
   '''
   This class pulls the cert list from the database, packages
   it in HTML and emails off to the recipient.
   '''
   def __init__(self,log):
      '''
   report = Reports(log)  - initialize report
   @param log: The logging object from logsimple
      '''
      self.log = log
      # Get times
      self.now = int( time.time() )
      self.thirty_days = self.now + 2592000
      self.seven_days = self.now + 604800

      try:
         # Connect to DB
         self.log.debug('Reporting, connecting to DB.')
         db = sq.connect(sys.path[0] + '/db/main.db')
         self.dbc = db.cursor()
      except:
         e = sys.exc_info()[1]
         self.log.critical('Reporting: Error connecting to Database - %s' % e)
         raise

   def _get_email_settings(self, report_id):
      self.dbc.execute('''
         SELECT SEND_REPORT,SENDER,SENDER_TITLE,TO_MAIL,
               SUBJECT,HIDE_ACK,DAILY,ON_DAY,TLS,SERVER,PORT,
               LOGIN,LOGIN_USER,LOGIN_PASS
         FROM EMAIL WHERE ID = ?
      ''', (report_id,))
      db_values_temp = self.dbc.fetchone()

      if db_values_temp is None:
         raise ValueError('No email settings found for report ID %s' % report_id)
      
      # Convert unicode into str
      self.log.debug('Reporting, convert email settings unicode.')
      db_values = []
      for i in db_values_temp:
         if type(i).__name__ == 'unicode':
            i = str(i)
         # Add new string to new list
         db_values.append(i)
      
      # Create email settings dict
      self.log.debug('Reporting, creating email settings dict.')
      db_keys = ['send_report','sender','sender_title','recipients','subject','hide_ack','daily','on_day','tls',
                  'server','port','login','login_user','login_crypt']
      return dict(list(zip(db_keys,db_values)))      

   def _cert_table(self,certs):
      '''
   Builds HTML table of certs
   @param certs: The list of cert dicts as formatted by _get_certs
      '''
      # If nothing in the list return None
      if len(certs) <= 0:
         return '<div align="center">None</div>'
      
      # Table headers
      cert_table = '''<table class="cert" align="center">
      <th>Cert CN</th>
      <th>Expiration Date (GMT)</th>
      <th>F5 Device</th>
      <th>Cert NAME</th>''' 
      
      # make one row for each cert
      for cert in certs:
         expire = time.strftime('%Y-%m-%d %H:%M',time.gmtime(cert['expire']) )
         device = self.dev_dict[cert['device']]
         cert_table += '''
      <tr>
         <td>%s</td>
         <td>%s</td>
         <td>%s</td>
         <td>%s</td>
      </tr>''' % (cert['cn'],expire,device,cert['name'])
      cert_table +=  '\r\n</table>'
      return cert_table
      
   def send_Cert_Report(self):
      '''
   Prepares a the message for sending. Gets setting from DB. Also
   pulls certs from DB and creates email message and headers sending.
      '''
      try:
         email_settings = self._get_email_settings(1)
      except:
         e = sys.exc_info()[1]
         self.log.critical('Email prepare - %s' % e)
         raise

      if not email_settings["send_report"]:
         self.log.info("Certificate email reports are disabled")
         return

      today = time.localtime().tm_wday
      #if not settings["daily"] and settings["on_day"] != today:
      #    log.info("No certificate report is scheduled for today")
      #    return

      # Get user password
      try:
         # Get crypto key
         self.log.debug('Email prepare, getting key from keystore.')
         with open(sys.path[0] + '/.keystore/backup.key','r') as psfile:
            key =  psfile.readline().rstrip()
      except:
         e = sys.exc_info()[1]
         self.log.critical('Can\'t get key from keystore - %s' % e)
         raise
      
      # Decrypting user password
      if email_settings['login']:
         self.log.debug('Email prepare, decrypting email password.')
         try:
            encryption = EncryptionManager(master_key_path=sys.path[0] + '/.keystore/backup.key')
            email_settings['login_pass'] = encryption.decrypt(email_settings['login_crypt'])    
         except:
            e = sys.exc_info()[1]
            self.log.critical('Can\'t decrypt email login password - %e' % e)
            raise
      
      # build device dict
      self.log.debug('Email prepare, building device list.')
      self.dbc.execute('SELECT ID,NAME FROM DEVICES') 
      self.dev_dict = {}
      for idn, name in self.dbc.fetchall():
         self.dev_dict[idn] = str(name)
      
      # Get certs expiring between 30 and 7 days
      self.log.debug('Email prepare, getting 30 to 7 certs.')
      self.dbc.execute('''SELECT ID,NAME,DEVICE,SUB_CN,EXPIRE FROM CERTS WHERE 
                     EXPIRE < ? AND EXPIRE > ? AND ACK = 0 ORDER BY EXPIRE''',
                     (self.thirty_days,self.seven_days) )
      thirty_to_seven = [ {'id':idn, 'name':name, 'device':device, 'cn':cn, 'expire':expire} 
               for idn, name, device, cn, expire in self.dbc.fetchall() ]
      
      # Get certs expiring between 7 days and now
      self.log.debug('Email prepare, getting 7 to now certs.')
      self.dbc.execute('''SELECT ID,NAME,DEVICE,SUB_CN,EXPIRE FROM CERTS WHERE 
                     EXPIRE < ? AND EXPIRE > ? AND ACK = 0 ORDER BY EXPIRE''', 
                     (self.seven_days,self.now) )
                     
      seven_to_now = [ {'id':idn, 'name':name, 'device':device, 'cn':cn, 'expire':expire} 
               for idn, name, device, cn, expire in self.dbc.fetchall() ]
            
      # Get expired certs
      self.log.debug('Email prepare, getting expired certs.')
      self.dbc.execute('''SELECT ID,NAME,DEVICE,SUB_CN,EXPIRE FROM CERTS WHERE 
                     EXPIRE < ?  AND ACK = 0 ORDER BY EXPIRE''', (self.now,) )
      expired = [ {'id':idn, 'name':name, 'device':device, 'cn':cn, 'expire':expire} 
               for idn, name, device, cn, expire in self.dbc.fetchall() ]
      
      # Get expired and expiring with in 30 days that have been acked
      self.log.debug('Email prepare, getting acked certs.')
      self.dbc.execute('''SELECT ID,NAME,DEVICE,SUB_CN,EXPIRE FROM CERTS WHERE 
                     EXPIRE < ? AND ACK = 1 ORDER BY EXPIRE''', (self.thirty_days,) )
      acked = [ {'id':idn, 'name':name, 'device':device, 'cn':cn, 'expire':expire} 
               for idn, name, device, cn, expire in self.dbc.fetchall() ]
      
      # build table of acked certs
      acked_certs = ''
      if not email_settings['hide_ack']:
         acked_certs = '''
   <div align="center"><strong>Certs Expired or Expiring Within 30 Days (Acknowledged)</strong></div>
   %s
   <br>''' % self._cert_table(acked)
      
      # Build email header
      self.log.debug('Email prepare, building header.')
      header = {
         'Subject': email_settings['subject']
      }
      # Build Email body
      self.log.debug('Email prepare, building message body.')
      email_settings['subtype'] = 'html'
      msg_body = '''
<html>
<body>
<style>
body {
   text-align:center;
}
table.cert {
   border: 1px solid #999999;
   border-collapse:collapse;
   text-align:center;
}
table.cert th {
   border: 1px solid #999999;
   border-collapse:collapse;
   padding:2px 12px 2px 12px;
   height: 25px;
  /* background-image:url('/images/banner.png');
   background-repeat:repeat-x; */
}
table.cert td {
   border: 1px solid #999999;
   border-collapse:collapse;
   padding:2px 12px 2px 12px;
}
table.title {
   text-align: center;
}
table.title th {
   font-size:30px;
   font-weight:bold;
}
</style>

   <table class="title" align="center">
      <th>Certificate Report</th>
      <tr><td>Config Backup for F5</td></tr>
   </table>
   <br />
   
   <div align="center"><strong>Certs Expiring in 30 to 7 Days (Not Acknowledged)</strong></div>
   %s
   <br>

   <div align="center"><strong>Certs Expiring Within 7 Days (Not Acknowledged)</strong></div>
   %s
   <br>
   
   <div align="center"><strong>Expired Certs (Not Acknowledged)</strong></div>
   %s
   <br>
   %s
</body>
</html>''' % (self._cert_table(thirty_to_seven),
         self._cert_table(seven_to_now),
         self._cert_table(expired),
         acked_certs )
      #Close DB connection
      self.log.debug('Email prepare, closing DB.')
      db.close

      email=EmailManager(self.log)
      email.send(
         email_settings,
         header,
         msg_body
      )
   
