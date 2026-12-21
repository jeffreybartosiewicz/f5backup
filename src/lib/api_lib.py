#!/usr/bin/env python
import os
import sys
import subprocess
from flask import Flask, jsonify, abort, request, make_response

# Get program libs
#sys.path.append('%s/lib' % sys.path[0])
#import m2secret
from lib.EncryptionManager import EncryptionManager
import lib.backup_adauth as backup_adauth

app = Flask(__name__)


############################################################
### Error handling 
############################################################
@app.errorhandler(400)
def bad_request(error):
   return make_response(jsonify( { 'error': 'BAD REQUEST' } ), 400)

@app.errorhandler(404)
def not_found(error):
   return make_response(jsonify( { 'error': 'RESOURCE NOT FOUND' } ), 404)

@app.errorhandler(405)
def bad_method(error):
   return make_response(jsonify( { 'error': 'METHOD NOT ALLOWED' } ), 405)

@app.errorhandler(500)
def server_error(error):
   return make_response(jsonify( { 'error': 'INTERNAL SERVER ERROR' } ), 500)

############################################################
### Start web service functions
############################################################
@app.route("/")
def hello():
   return '''<html>
<h1>F5 Backup API Functions</h1>
<p><strong>status</strong><br />
URI - /api/v1.0/status<br />
Description - Function to use as a health check for web service</p>
<p><strong>encrypt</strong><br />
URI - /api/v1.0/crypto/encrypt/<br />
Description - Encrypt string using key from file</p>
<html>'''

@app.route("/api/v1.0/status")
def status():
   '''
Health check for web service and f5backup daemon
   '''
   result = subprocess.run(
        ["systemctl", "is-active", "--quiet", "f5backup.timer"],
        check=False
        )
   print("returncode: ", result.returncode)
   if result.returncode:
      return jsonify( {'status' : 'ERROR','error': 'Backup service is down!' } )
   else:
      return jsonify( {'status' : 'GOOD'} )

@app.route('/api/v1.0/crypto/encrypt/', methods = ['POST'])
def encrypt():
   '''
Encryption function - encrypt string using key from file
   '''
   try:
      # Check for element string and that it is not blank
      if 'string' not in request.json.keys():
         abort(400)
      elif not request.json or len(request.json['string']) == 0:
         abort(400)
   except:
      abort(400)
   
   # Get encryption password or give 500 error
      #return { 'name' : raw_creds['name'], 'passwd' : encryption.decrypt(raw_creds['passwd']) }

   try:
      encryption = EncryptionManager('%s/.keystore/backup.key' % sys.path[0])
#      with open('%s/.keystore/backup.key' % sys.path[0],'r') as psfile:
#         cryptokey = psfile.readline().rstrip()
   except Exception as e:
      print(f"An error Cccurd: {e}")
      abort(500)
   
   # Encrypt string and return response, m2secret does not like unicode
   #secret = m2secret.Secret()
   #secret.encrypt(str(request.json['string']), cryptokey)
   #serialized = secret.serialize().decode('ascii')
   serialized = encryption.encrypt(request.json['string'])
   
   return jsonify( {'result' : serialized } )

@app.route('/api/v1.0/adauth/authenticate/', methods = ['POST'])
def adauth():
   '''
   adauth function - authenticate user against AD.
   
   POST JSON -
   @param user:   The username string to authenticate. 
   @param passwd: The password string of the user.
   
   Return JSON -
   @param result:    A True/False string for user credential validity.
   @param memberOf:  An array of users group memberships if auth passed.
   
   if False instead of memberOf -
   @param error:  A string containing the error of why the user 
   '''
   #Input validation
   if not request.is_json:
      abort(400)

   data = request.get_json()

   if not isinstance(data, dict):
      abort(400)

   if not all(
      isinstance(data.get(key), str) and data[key]
      for key in ('user', 'passwd')
   ):
      abort(400)

   # Authenticate
   try:
      result = backup_adauth.adauthenicate(
                  str(request.json['user']),
                  str(request.json['passwd'])
                  )
   except:
      e = sys.exc_info()[1]
      #log.error('%s' % e )
      abort(500)
   if result[0] == False:
      return jsonify( {'result': 'False' ,'error': result[1]} )
   elif result[0] == True:
      return jsonify( {'result': 'True','memberOf': result[1]} )
   else:
      abort(500)
