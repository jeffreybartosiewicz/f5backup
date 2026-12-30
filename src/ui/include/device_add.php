<?php
require_once '/opt/f5backup/ui/include/PestJSON.php';

$title = "Add Device";

$contents = "";
// validate required inputs
function validate_input(){
   // required inputs
    $required = array(
        'name',
        'ip',
        'user',
        'password',
        'password2'
    );

	// Check for required inputs
	foreach ($required as $key) {
        if (!isset($_POST[$key]) || !is_string($_POST[$key]) || trim($_POST[$key]) == '') {
            return "<p>Missing or invalid input</p>";
        }
    }
	// Check for bad characters in name and IP
	if ( bad_chars($_POST["name"]) || bad_chars($_POST["ip"])) {
		return "<p>Device name or IP address can't contain spaces or the following special characters: ' \" = % ; < > --</p>";
	}
	// Check if passwords match
	if ($_POST["password"] != $_POST["password2"]) {
        return "<p>Device User Passwords do not match!</p>"; 
    }
}

// Check for certain SQL chars
function bad_chars ($input) {
	if ( preg_match('/([\'\"%=;<>\s]|--)/', $input) ) {
		return 1;
	} else {
		return 0;
	};
};

$name = "";
$ip = "";
$dns = false;
$user = "";
$password = "";
$password2 = "";
$device_status = 1;

// If post then update DB
if ($_SERVER['REQUEST_METHOD'] == "POST" && $_POST["change"] == "Add") {
	// If input contains bad chars then give errors
	$name = $_POST["name"];
	$ip = $_POST["ip"];
	$dns = isset($_POST["dns"]);
	$user = $_POST["user"];
	$password = $_POST["password"];
	$password2 = $_POST["password2"];
	$device_status = $_POST["device_status"];
	
	$contents = validate_input();
    if ($contents == "") {
		if ($dns) { $ip = "NULL"; };
		// If all checks pass then insert into DB
		// Get encrypted password string
		$pest = new PestJSON('http://127.0.0.1:5380');
		$data = array('string' => $password );
		$pass = $pest->post('/api/v1.0/crypto/encrypt/',$data);
		$pass = $pass['result'];

		//if ($error == 0) { 
		$time = time();
		$sth = $dbcore->prepare("INSERT INTO DEVICES ('NAME','IP','DATE_ADDED','CID_TIME','LAST_DATE','USERNAME','PASSWD','IS_ENABLED') 
									VALUES (:name,:ip,$time,0,0,:user,:password,:device_status)");
		$sth->bindValue(':name',$name); 
		$sth->bindValue(':ip',$ip); 
		$sth->bindValue(':user',$user);
		$sth->bindValue(':password',$pass);
		$sth->bindValue(':device_status',$device_status); 
		$sth->execute();
		//};				
		$contents .= "\t<p>Device has been added: ".$name."</p>\n";
		$name = "";
		$ip = "";
		$dns = false;
		$user = "";
		$password = "";
		$password2 = "";
		$device_status = 1;
	};
} 

$dnsChecked = $dns ? 'checked' : '';
$statusDisabled = $device_status == 0 ? 'selected' : '';
$statusEnabled = $device_status == 1 ? 'selected' : '';

$contents .= <<<EOD
	<form action="devicemod.php?page=Add" method="post">
	<table class="pagelet_table">
		<tr class="pglt_tb_hdr"><td colspan="2">Add New Device</td></tr>
		<tr class="odd">
			<td>Device Name</td>
			<td><input type="text" name="name" class="input" maxlength="50" value="$name"></td>
		</tr>
		<tr class="even">
			<td>Use DNS name ?</td>
			<td><input type="checkbox" name="dns" value="NULL" $dnsChecked></td>
		</tr>
		<tr class="odd">
			<td>IP Address</td>
			<td><input type="text" name="ip" id="ip" class="input" value="$ip"></td>
		</tr>
		<tr class="even">
			<td>Backup User Name</td>
			<td><input type="text" name="user" size="15" maxlength="50" value="$user"></td>
		</tr>
		<tr class="odd"><td>Backup User Password</td>
			<td><input type="password" name="password" class="input" maxlength="50" value="$password"></td>
		</tr>
		<tr class="even"><td>Confirm Password</td>
			<td><input type="password" name="password2" class="input" maxlength="50" value="$password2"></td>
		</tr>
		<tr class="odd"><td>Device Backup Status</td>
			<td><select name="device_status">
				<option value="0" $statusDisabled>DISABLED</option>
				<option value="1" $statusEnabled>ENABLED</option>
			</select></td>
		</tr>
	</table>
	<input type="submit" name="change" value="Add">
	</form>\n
EOD;
?>