<?php
include("include/session.php");
include("include/dbconnect.php");
include("include/dbcore.php");

# include common content
include("include/header.php");
include("include/menu.php");

$script = <<<EOD
\n<script>
// Filter rows using all column filter inputs simultaneously
function filterTable() {
   const filters = Array.from(document.querySelectorAll("#certTable .col-filter")).map(input => ({
      colIndex: parseInt(input.dataset.col, 10),
      value: input.value.trim().toLowerCase()
   }));

   const rows = document.querySelectorAll("#certTable tbody tr");
   let visibleIndex = 0;

   rows.forEach(row => {
      const cb = row.querySelector('input[type="checkbox"]');
      const isMatch = filters.every(filter => {
         if (!filter.value) return true;
         const cellText = row.cells[filter.colIndex].innerText.trim().toLowerCase();
         return cellText.includes(filter.value);
      });

      if (isMatch) {
         row.style.display = "";
         row.className = (visibleIndex % 2 === 0) ? "odd" : "even";
         if (cb) cb.disabled = false;
         visibleIndex++;
      } else {
         row.style.display = "none";
         if (cb) cb.disabled = true;
      }
   });
}

// Toggle only currently visible checkboxes from the header
function toggleAll(source) {
   const rows = document.querySelectorAll("#certTable tbody tr");
   rows.forEach(row => {
      const cb = row.querySelector('input[type="checkbox"]');
      if (!cb) return;

      if (source.checked) {
         // Only check rows that are currently visible
         if (row.style.display !== "none") {
            cb.checked = true;
         }
      } else {
         // Uncheck ALL rows, including hidden ones
         cb.checked = false;
      }
   });
}

// Sort table by column index and re-apply odd/even styling to visible rows
let sortDirections = {};
function sortTable(colIndex) {
   const table = document.getElementById("certTable");
   const tbody = table.tBodies[0];
   const rows = Array.from(tbody.rows);
   
   sortDirections[colIndex] = !sortDirections[colIndex];
   const asc = sortDirections[colIndex];

   rows.sort((rowA, rowB) => {
      const cellA = rowA.cells[colIndex].innerText.trim().toLowerCase();
      const cellB = rowB.cells[colIndex].innerText.trim().toLowerCase();
      
      if (!isNaN(cellA) && !isNaN(cellB) && cellA !== "" && cellB !== "") {
         return asc ? cellA - cellB : cellB - cellA;
      }
      return asc ? cellA.localeCompare(cellB) : cellB.localeCompare(cellA);
   });

   let visibleIndex = 0;
   rows.forEach(row => {
      tbody.appendChild(row);
      if (row.style.display !== "none") {
         row.className = (visibleIndex % 2 === 0) ? "odd" : "even";
         visibleIndex++;
      }
   });
}
// Sync #selectAll checkbox state when individual checkboxes are clicked
document.querySelector("#certTable tbody").addEventListener("change", function(e) {
   if (e.target && e.target.type === "checkbox") {
      const selectAll = document.getElementById("selectAll");

      if (!e.target.checked) {
         // Immediately uncheck master box if any single box is unchecked
         selectAll.checked = false;
      } else {
         // Optional: Automatically check master box if ALL visible checkboxes are now checked
         const visibleCheckboxes = Array.from(
            document.querySelectorAll("#certTable tbody tr")
         )
            .filter(row => row.style.display !== "none")
            .map(row => row.querySelector('input[type="checkbox"]'))
            .filter(Boolean);

         selectAll.checked = visibleCheckboxes.length > 0 && visibleCheckboxes.every(cb => cb.checked);
      }
   }
});
</script>
EOD;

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
      $expire = "<strong class=\"error\">$expire (Expired)</strong>";
   } elseif ( ($row['EXPIRE'] - $time) <= 2592000) {
   //Or if cert is expiring within 30 days
      $days = intval(($row['EXPIRE'] - $time) / 86400);
      $expire = "<strong class=\"warning\">$expire (Expires in $days days)</strong>";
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
         if ( $dbcore->inTransaction() ) { $dbcore->rollBack(); };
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
   <table class="pagelet_table">
      <tr class="pglt_tb_hdr"><td>Info</td><td>Value</td></tr>
      <tr class="odd"><td>Name</td><td>$name</td></tr>
      <tr class="even">
         <td>Device</td>
         <td><a href="devices.php?page=device&id=$device">$devname</a></td>
      </tr>
      <tr class="odd"><td>Issuer</td><td>$issuer</td></tr>
      <tr class="even"><td>Expiration Date (GMT)</td><td>$expire</td></tr>      
      <tr class="odd"><td>Serial #</td><td>$sn</td></tr>
      <tr class="even"><td>Key Length</td><td>$key</td></tr>
      <tr class="odd"><td>Subject</td><td><pre>
C=$sub_c
S=$sub_s
L=$sub_l
O=$sub_o
OU=$sub_ou
CN=$sub_cn
</pre></td>
      </tr>
      <tr class="even">
         <td>Acknowledge Cert</td>
         <td>
         <input type="radio" name="ack" value="1" $ackY>Yes
         <input type="radio" name="ack" value="0" $ackN>No
         </td>
      </tr>
   </table>
   <input type="submit"name="submit"value="Update">
   </form>\n
EOD;
} else {
   $message = '' ;
   if ($_SERVER['REQUEST_METHOD'] == "POST") {
      include("include/certstable_post.php");
   }
// Else get all certs
   // If not present device list
   $contents = <<<EOD
      <form action="certs.php" method="post">
         $message
         <table class="pagelet_table" id="certTable">
            <thead>
               <tr class="pglt_tb_hdr">
                  <th><input type="checkbox" id="selectAll" onclick="toggleAll(this)"></th>
                  <th onclick="sortTable(1)" style="cursor:pointer;">Cert Name &#x2195;</th>
                  <th onclick="sortTable(2)" style="cursor:pointer;">Device &#x2195;</th>
                  <th onclick="sortTable(3)" style="cursor:pointer;">CN &#x2195;</th>
                  <th onclick="sortTable(4)" style="cursor:pointer;">Expiration (GMT) &#x2195;</th>
                  <th onclick="sortTable(5)" style="cursor:pointer;">Acknowledged &#x2195;</th>
               </tr>
               <tr class="pglt_tb_filter">
                  <th></th>
                  <th><input type="text" class="col-filter" data-col="1" onkeyup="filterTable()" onkeydown="if(event.key==='Enter') event.preventDefault();" placeholder="Filter Cert..." style="width:95%;"></th>
                  <th><input type="text" class="col-filter" data-col="2" onkeyup="filterTable()" onkeydown="if(event.key==='Enter') event.preventDefault();" placeholder="Filter Device..." style="width:95%;"></th>
                  <th><input type="text" class="col-filter" data-col="3" onkeyup="filterTable()" onkeydown="if(event.key==='Enter') event.preventDefault();" placeholder="Filter CN..." style="width:95%;"></th>
                  <th><input type="text" class="col-filter" data-col="4" onkeyup="filterTable()" onkeydown="if(event.key==='Enter') event.preventDefault();" placeholder="Filter Date..." style="width:95%;"></th>
                  <th><input type="text" class="col-filter" data-col="5" onkeyup="filterTable()" onkeydown="if(event.key==='Enter') event.preventDefault();" placeholder="Filter Ack..." style="width:95%;"></th>
               </tr>
            </thead>
            <tbody>\n
EOD;

   // Get list of certs from DB
   $sql = "SELECT ID,NAME,DEVICE,SUB_CN,EXPIRE,ACK FROM CERTS ORDER BY EXPIRE";

   // loop through array to make cert table
   $count = 1;
   $time = time();
   foreach ($dbcore->query($sql) as $row) {
      $id = $row['ID'];
      $name = $row['NAME'];
      $device = $row['DEVICE'];
      $devname = $devarray[$device];
      $cn = $row['SUB_CN'];
      $ack = $row['ACK'] ? 'Yes' : 'No';
      $class = "even";
      if ($count & 1 ) {$class = "odd";};

      $expire = gmdate('Y-m-d H:i',$row['EXPIRE']);
      if ($row['EXPIRE'] <= $time) {
      // If cert is expired then make bold red
         $expire = "<strong class=\"error\">$expire</strong>";
      } elseif ( ($row['EXPIRE'] - $time) <= 2592000) {
      //Or if cert is expiring within 30 days
         $expire = "<strong class=\"warning\">$expire</strong>";
      };
      
      $contents .= "\t\t\t\t\t\t\t<tr class=\"$class\"><td><input type='checkbox' name='selected[]' value='$id'></td>";
      $contents .= "<td><a href=\"certs.php?id=$id\">$name</a>";
      $contents .= "<td><a href=\"devices.php?page=device&id=$device\">$devname</a></td><td>$cn</td><td>$expire</td><td>$ack</td></tr>\n";
      $count++;
   };
   $contents .= <<<EOD
            </tbody>
         </table>
         <input type='submit' name='submit' value='Acknowledge'>
         <input type='submit' name='submit' value='Delete' 
            onclick="return confirm('Are you sure you want to delete the selected certificate records?\n\nThis action only removes records from the local database. Certificates still present on the F5 devices will be rediscovered during the next successful certificate collection.');">
      </form>

EOD;
   $contents .= $script;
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