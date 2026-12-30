<?php
require_once '/opt/f5backup/ui/include/PestJSON.php';

$title = "Add Device";

$contents = "";
// validate required inputs
function validate_input(){
   // required inputs
    $required = array(
        'name',
        'dns',
        'ip',
        'user',
        'password',
        'password2',
        'device_status'
    );

	// Check for required inputs
	foreach ($required as $key) {
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
            $contents .= "<p>Missing or invalid input</p>";
			return false;
        }
    }
	// Check for bad characters in name and IP
	if ( bad_chars($_POST["name"]) || bad_chars($_POST["ip"])) {
		$contents .= "<p>Device name or IP address can't contain spaces or the following special characters: ' \" = % ; < > --</p>";
		return false;
	}
	// Check if passwords match
	if ($_POST["password"] != $_POST["password2"]) {
        $contents .= "<p>Device User Passwords do not match!</p>"; 
		return false;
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

// If post then update DB
if ($_SERVER['REQUEST_METHOD'] == "POST" && $_POST["change"] == "Add") {
	// If input contains bad chars then give errors
	$ip = $_POST["ip"];
	$dns = isset($_POST["dns"]);

    if (validate_input()) {
		if ($dns) { $ip = "NULL"; };
		// If all checks pass then insert into DB
		// Get encrypted password string
		$pest = new PestJSON('http://127.0.0.1:5380');
		$data = array('string' => $_POST["password"] );
		$pass = $pest->post('/api/v1.0/crypto/encrypt/',$data);
		$pass = $pass['result'];

		//if ($error == 0) { 
		$time = time();
		$sth = $dbcore->prepare("INSERT INTO DEVICES ('NAME','IP','DATE_ADDED','CID_TIME','LAST_DATE','USERNAME','PASSWD','IS_ENABLED') 
									VALUES (:name,:ip,$time,0,0,:user,:password,1)");
		$sth->bindValue(':name',$_POST["name"]); 
		$sth->bindValue(':ip',$ip); 
		$sth->bindValue(':user',$_POST["user"]);
		$sth->bindValue(':password',$pass);
		$sth->execute();
		//};				
		$contents .= "\t<p>Device has been added: ".$_POST["name"]."</p>\n";
	};
} 

$contents .= <<<EOD
	<form action="devicemod.php?page=Add" method="post">
	<table class="pagelet_table">
		<tr class="pglt_tb_hdr"><td colspan="2">Add New Device</td></tr>
		<tr class="odd">
			<td>Device Name</td>
			<td><input type="text" name="name" class="input" maxlength="50" value=""></td>
		</tr>
		<tr class="even">
			<td>Use DNS name ?</td>
			<td><input type="checkbox" name="dns" value="NULL"></td>
		</tr>
		<tr class="odd">
			<td>IP Address</td>
			<td><input type="text" name="ip" id="ip" class="input" value=""></td>
		</tr>
		<tr class="even">
			<td>Backup User Name</td>
			<td><input type="text" name="user" size="15" maxlength="50" value=""></td>
		</tr>
		<tr class="odd"><td>Backup User Password</td>
			<td><input type="password" name="password" class="input" maxlength="50" value=""></td>
		</tr>
		<tr class="even"><td>Confirm Password</td>
			<td><input type="password" name="password2" class="input" maxlength="50" value=""></td>
		</tr>
		<tr class="odd"><td>Device Backup Status</td>
			<td><select name="device_status">
				<option value="0">DISABLED</option>
				<option value="1" selected>ENABLED</option>
			</select></td>
		</tr>
	</table>
	<input type="submit" name="change" value="Add">
	</form>\n
EOD;
?>