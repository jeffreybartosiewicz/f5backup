<?php
include("include/session.php");
include("include/dbconnect.php");
include("include/dbcore.php");

# include common content
include("include/header.php");
include("include/menu.php");


# Make device array
$sth = $dbcore->query("SELECT NAME,ID FROM DEVICES ORDER BY NAME");
$sth->execute();      
foreach ($sth->fetchAll() as $dev) {
   $devarray[$dev['ID']] = $dev['NAME'];
};

// Are we requesting one cert detail ?
if (isset($_GET["id"]) && is_numeric($_GET["id"])) {
   $id = $_GET["id"];
   // Get cert details
   $time = time();
   $sth = $dbcore->prepare("SELECT NAME,DEVICE,ISSUER,SN,
                           KEY,SUB_C,SUB_S,SUB_L,SUB_O,
                           SUB_OU,SUB_CN,EXPIRE,ACK
                           FROM CERTS WHERE ID = ?");
   $sth->bindParam(1,$_GET["id"]); 
   $sth->execute();
   
   $row = $sth->fetch();
   $name = $row['NAME'];
   $device = $row['DEVICE'];
   $devname = $devarray[$device];
   $issuer = $row['ISSUER'];
   $sn = $row['SN'];
   $key = $row['KEY'];
   $sub_c = $row['SUB_C'];
   $sub_s = $row['SUB_S'];
   $sub_l = $row['SUB_L'];
   $sub_o = $row['SUB_O'];
   $sub_ou = $row['SUB_OU'];
   $sub_cn = $row['SUB_CN'];
   $ack =  $row['ACK'];
   $title = $sub_cn;

   // Cert expiration
   $expire = gmdate('Y-m-d H:i',$row['EXPIRE']);
   if ($row['EXPIRE'] <= $time) {
   // If cert is expired then make bold red
      $expire = "<strong class=\"error\">$expire (Expired)<strong>";
   } elseif ( ($row['EXPIRE'] - $time) <= 2592000) {
   //Or if cert is expiring within 30 days
      $days = intval(($row['EXPIRE'] - $time) / 86400);
      $expire = "<strong class=\"warning\">$expire (Expires in $days days)<strong>";
   };

   // Is this a POST ?
   $message = '' ;
   if ($_SERVER['REQUEST_METHOD'] == "POST") {
      try {
         // Update ack
         if ( $ack != $_POST['ack'] ) {
            // RBAC check
            if ( $_SESSION['role'] != 1 ) {
               throw new Exception("Only administrators can acknowledge certs!"); 
            };
         
            // Is this input valid
            if (! in_array( $_POST['ack'],array(0,1)) ) {
               throw new Exception("Ack input not valid"); 
            };
            
            // Write mode to DB
            $sth = $dbcore->prepare("UPDATE CERTS SET ACK = ? WHERE ID = ?");
            $sth->bindParam(1,$_POST['ack']); 
            $sth->bindParam(2,$id); 
            $sth->execute();
         };
         $ack = $_POST['ack'];
         $message = "<p>Cert acknowledgement updated.</p>";
      } catch (Exception $e) {
         if ( $dbcore->inTransaction ) { $dbcore->rollBack(); };
         $message = '<p class="error">Error: '.$e->getMessage().'</p>';
      };
   };

   // Which radio buttons are checked, build after post
   $ackY = '';
   $ackN = '';
   if ( $ack ) {
      $ackY = 'checked';
   } else {
      $ackN = 'checked';
   };
   
   $contents = <<<EOD
<form action="certs.php?id=$id" method="post">
   $message
   <table class="pagelet_table" id="certTable">
      <thead>
         <tr class="pglt_tb_hdr">
            <th><input type="checkbox" id="selectAll" onclick="toggleAll(this)"></th>
            <th onclick="sortTable(1)" style="cursor:pointer;">Info &#x2195;</th>
            <th onclick="sortTable(2)" style="cursor:pointer;">Value &#x2195;</th>
         </tr>
      </thead>
      <tbody>
         <tr class="odd">
            <td><input type="checkbox" name="selected[]" value="name"></td>
            <td>Name</td>
            <td>$name</td>
         </tr>
         <tr class="even">
            <td><input type="checkbox" name="selected[]" value="device"></td>
            <td>Device</td>
            <td><a href="devices.php?page=device&id=$device">$devname</a></td>
         </tr>
         <tr class="odd">
            <td><input type="checkbox" name="selected[]" value="issuer"></td>
            <td>Issuer</td>
            <td>$issuer</td>
         </tr>
         <tr class="even">
            <td><input type="checkbox" name="selected[]" value="expire"></td>
            <td>Expiration Date (GMT)</td>
            <td>$expire</td>
         </tr>      
         <tr class="odd">
            <td><input type="checkbox" name="selected[]" value="sn"></td>
            <td>Serial #</td>
            <td>$sn</td>
         </tr>
         <tr class="even">
            <td><input type="checkbox" name="selected[]" value="key"></td>
            <td>Key Length</td>
            <td>$key</td>
         </tr>
         <tr class="odd">
            <td><input type="checkbox" name="selected[]" value="subject"></td>
            <td>Subject</td>
            <td><pre>
C=$sub_c
S=$sub_s
L=$sub_l
O=$sub_o
OU=$sub_ou
CN=$sub_cn
</pre></td>
         </tr>
         <tr class="even">
            <td><input type="checkbox" name="selected[]" value="ack"></td>
            <td>Acknowledge Cert</td>
            <td>
               <input type="radio" name="ack" value="1" $ackY>Yes
               <input type="radio" name="ack" value="0" $ackN>No
            </td>
         </tr>
      </tbody>
   </table>
   <input type="submit" name="submit" value="Update">
</form>
<script>
// Toggle all checkboxes from the header
function toggleAll(source) {
   const checkboxes = document.querySelectorAll('#certTable tbody input[type="checkbox"]');
   checkboxes.forEach(cb => cb.checked = source.checked);
}

// Sort table by column index and re-apply odd/even row styling
let sortDirections = {};
function sortTable(colIndex) {
   const table = document.getElementById("certTable");
   const tbody = table.tBodies[0];
   const rows = Array.from(tbody.rows);
   
   // Toggle ascending/descending
   sortDirections[colIndex] = !sortDirections[colIndex];
   const asc = sortDirections[colIndex];

   rows.sort((rowA, rowB) => {
      const cellA = rowA.cells[colIndex].innerText.trim().toLowerCase();
      const cellB = rowB.cells[colIndex].innerText.trim().toLowerCase();
      
      // Handle numeric sorting (e.g., Key Length)
      if (!isNaN(cellA) && !isNaN(cellB) && cellA !== "" && cellB !== "") {
         return asc ? cellA - cellB : cellB - cellA;
      }
      return asc ? cellA.localeCompare(cellB) : cellB.localeCompare(cellA);
   });

   // Re-append sorted rows and fix zebra striping
   rows.forEach((row, index) => {
      row.className = (index % 2 === 0) ? "odd" : "even";
      tbody.appendChild(row);
   });
}
</script>\n
EOD;
} else {
// Else get all certs
   // If not present device list
   $contents = "\t\t<table class=\"pagelet_table\">\n";
   $contents .= "\t\t<tr class=\"pglt_tb_hdr\"><td>Cert Name</td><td>Device</td>";
   $contents .= "<td>CN</td><td>Expiration (GMT)</td></tr>\n";

   // Get list of certs from DB
   $sql = "SELECT ID,NAME,DEVICE,SUB_CN,EXPIRE FROM CERTS ORDER BY EXPIRE";
    

   // loop through array to make cert table
   $count = 1;
   $time = time();
   foreach ($dbcore->query($sql) as $row) {
      $id = $row['ID'];
      $name = $row['NAME'];
      $device = $row['DEVICE'];
      $devname = $devarray[$device];
      $cn = $row['SUB_CN'];
      $class = "even";
      if ($count & 1 ) {$class = "odd";};

      $expire = gmdate('Y-m-d H:i',$row['EXPIRE']);
      if ($row['EXPIRE'] <= $time) {
      // If cert is expired then make bold red
         $expire = "<strong class=\"error\">$expire<strong>";
      } elseif ( ($row['EXPIRE'] - $time) <= 2592000) {
      //Or if cert is expiring within 30 days
         $expire = "<strong class=\"warning\">$expire<strong>";
      };
      
      $contents .= "\t\t<tr class=\"$class\"><td><a href=\"certs.php?id=$id\">$name</a>";
      $contents .= "<td><a href=\"devices.php?page=device&id=$device\">$devname</a></td><td>$cn</td><td>$expire</td></tr>\n";
      $count++;
   };
   $contents .= "\t\t</table>\n";
};
# Page HTML
?>
   <div id="pagelet_title">
      <a href="certs.php">Certificates </a><?php if ( isset($title) ) {echo "> $title";} ?> 
   </div> 
   <div id="pagelet_body">
<?php
echo $contents;

echo "</div>";
include("include/footer.php");

/* Close DB  */
$dbcore = null;
$dbh = null;
?>