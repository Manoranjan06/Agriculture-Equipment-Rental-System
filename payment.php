<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);
include('includes/dbconnection.php');
if (!isset($_SESSION['uid'])) {
    header('location:login.php');
    exit();
}

$bookingid = $_GET['bookingid'] ?? '';
if (!$bookingid) {
    echo "Invalid booking.";
    exit();
}

// Fetch booking details with product info
$query = mysqli_query($con, "SELECT b.*, p.RentPrice FROM tblbooking b JOIN tblproduct p ON b.ProductID = p.ID WHERE b.BookingNumber='$bookingid' AND b.UserID='".$_SESSION['uid']."'");
$row = mysqli_fetch_assoc($query);
if (!$row) {
    echo "Booking not found.";
    exit();
}

// Auto-calculate and update TotalCost if not set
if (empty($row['TotalCost']) || $row['TotalCost'] == 0) {
    $from = strtotime($row['FromDate']);
    $to = strtotime($row['ToDate']);
    $days = ($to - $from) / (60 * 60 * 24);
    if ($days < 1) $days = 1; // Minimum 1 day
    $qty = (int)$row['Quantity'];
    $price = (float)$row['RentPrice'];
    $total = $days * $qty * $price;
    $row['TotalCost'] = $total;
    // Update in DB
    mysqli_query($con, "UPDATE tblbooking SET TotalCost='$total' WHERE BookingNumber='$bookingid'");
}

if (isset($_POST['pay'])) {
    $method = $_POST['payment_method'];
    // If manual amount is entered, update TotalCost
    if ((empty($row['TotalCost']) || $row['TotalCost'] == 0) && isset($_POST['manual_amount'])) {
        $manual_amount = floatval($_POST['manual_amount']);
        if ($manual_amount <= 0) {
            echo "<script>alert('Please enter a valid amount.');window.history.back();</script>";
            exit();
        }
        $row['TotalCost'] = $manual_amount;
        mysqli_query($con, "UPDATE tblbooking SET TotalCost='$manual_amount' WHERE BookingNumber='$bookingid'");
    }
    if ($method === 'UPI') {
        $upi_id = $_POST['upi_id'] ?? '';
        if (!$upi_id) {
            echo "<script>alert('Please enter a UPI ID for demo payment.');window.history.back();</script>";
            exit();
        }
        $remark = 'Paid via UPI (Demo UPI: ' . htmlspecialchars($upi_id) . ')';
    } else if ($method === 'Credit/Debit Card') {
        $card_number = $_POST['card_number'] ?? '';
        $card_name = $_POST['card_name'] ?? '';
        $card_expiry = $_POST['card_expiry'] ?? '';
        $card_cvv = $_POST['card_cvv'] ?? '';
        if (!$card_number || !$card_name || !$card_expiry || !$card_cvv) {
            echo "<script>alert('Please fill all card details for demo payment.');window.history.back();</script>";
            exit();
        }
        $remark = 'Paid via Card (Demo Card: ' . htmlspecialchars($card_number) . ', Name: ' . htmlspecialchars($card_name) . ', Expiry: ' . htmlspecialchars($card_expiry) . ')';
    } else {
        $remark = 'Paid via ' . $method;
    }

    // Perform the database update and check for success
    $update_query = mysqli_query($con, "UPDATE tblbooking SET Status='Paid', Remark='$remark' WHERE BookingNumber='$bookingid'");

    if ($update_query) {
        // Success: Show alert and redirect
        echo "<script>alert('Payment successful!');window.location.href='index.php';</script>";
        exit(); // Stop further execution after redirect
    } else {
        // Handle database error
        echo "<script>alert('Error updating booking details. Please try again.');window.history.back();</script>";
        exit(); // Stop further execution
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Payment</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<?php include_once('includes/header.php'); ?>
<div class="hero-wrap hero-bread" style="background-image: url('images/bg_1.jpg');">
  <div class="container">
    <div class="row no-gutters slider-text align-items-center justify-content-center">
      <div class="col-md-9 ftco-animate text-center">
        <p class="breadcrumbs"><span class="mr-2"><a href="index.php">Home</a></span> <span>Payment</span></p>
        <h1 class="mb-0 bread">Payment</h1>
      </div>
    </div>
  </div>
</div>
<div class="container" style="margin-top:40px;">
    <h2>Payment for Booking #<?php echo $bookingid; ?></h2>
    <?php if (!empty($row['TotalCost']) && $row['TotalCost'] > 0) { ?>
        <div style="font-size:1.5em; margin-bottom:20px; color:#155724; background:#d4edda; border:1px solid #c3e6cb; padding:15px; border-radius:8px; max-width:400px;">
            <strong>Amount to be Paid:</strong> Rs. <?php echo $row['TotalCost']; ?>
        </div>
    <?php } ?>
    <form method="post" id="paymentForm" onsubmit="return validatePayment();">
        <?php if (empty($row['TotalCost']) || $row['TotalCost'] == 0) { ?>
            <label>Enter Amount to be Paid: <span style="color:red;">*</span></label><br>
            <input type="number" name="manual_amount" id="manual_amount" min="1" required placeholder="Enter amount"><br><br>
        <?php } ?>
        <label>Select Payment Method: <span style="color:red;">*</span></label><br>
        <select name="payment_method" id="payment_method" required onchange="toggleUPI(); toggleCard();">
            <option value="">--Select--</option>
            <option value="Cash on Delivery">Cash on Delivery</option>
            <option value="UPI">UPI</option>
            <option value="Credit/Debit Card">Credit/Debit Card</option>
        </select><br><br>
        <div id="upiField" style="display:none;">
            <label>Enter UPI ID (Demo): <span style="color:red;">*</span></label><br>
            <input type="text" name="upi_id" id="upi_id" placeholder="example@upi" autocomplete="off">
            <br><br>
        </div>
        <div id="cardField" style="display:none;">
            <label>Card Number: <span style="color:red;">*</span></label><br>
            <input type="text" name="card_number" id="card_number" maxlength="19" placeholder="1234 5678 9012 3456" autocomplete="off"><br><br>
            <label>Cardholder Name: <span style="color:red;">*</span></label><br>
            <input type="text" name="card_name" id="card_name" placeholder="Name on Card" autocomplete="off"><br><br>
            <label>Expiry Date: <span style="color:red;">*</span></label><br>
            <input type="text" name="card_expiry" id="card_expiry" maxlength="5" placeholder="MM/YY" autocomplete="off"><br><br>
            <label>CVV: <span style="color:red;">*</span></label><br>
            <input type="password" name="card_cvv" id="card_cvv" maxlength="4" placeholder="CVV" autocomplete="off"><br><br>
        </div>
        <button type="submit" name="pay" class="btn btn-primary py-3 px-5">Pay Now</button>
    </form>
</div>
<script>
function toggleUPI() {
    var method = document.getElementById('payment_method').value;
    document.getElementById('upiField').style.display = (method === 'UPI') ? 'block' : 'none';
}
function toggleCard() {
    var method = document.getElementById('payment_method').value;
    document.getElementById('cardField').style.display = (method === 'Credit/Debit Card') ? 'block' : 'none';
}
function validatePayment() {
    var method = document.getElementById('payment_method').value;
    if(!method) {
        alert('Please select a payment method.');
        return false;
    }
    if(method === 'UPI') {
        var upi = document.getElementById('upi_id').value.trim();
        if(!upi) {
            alert('Please enter a UPI ID for demo payment.');
            document.getElementById('upi_id').focus();
            return false;
        }
    }
    if(method === 'Credit/Debit Card') {
        var cardNumber = document.getElementById('card_number').value.trim();
        var cardName = document.getElementById('card_name').value.trim();
        var cardExpiry = document.getElementById('card_expiry').value.trim();
        var cardCVV = document.getElementById('card_cvv').value.trim();
        if(!cardNumber) {
            alert('Please enter your card number.');
            document.getElementById('card_number').focus();
            return false;
        }
        if(!cardName) {
            alert('Please enter the cardholder name.');
            document.getElementById('card_name').focus();
            return false;
        }
        if(!cardExpiry) {
            alert('Please enter the card expiry date.');
            document.getElementById('card_expiry').focus();
            return false;
        }
        if(!cardCVV) {
            alert('Please enter the card CVV.');
            document.getElementById('card_cvv').focus();
            return false;
        }
    }
    var amountField = document.getElementById('manual_amount');
    if(amountField && amountField.value.trim() === '') {
        alert('Please enter the amount to be paid.');
        amountField.focus();
        return false;
    }
    return true;
}
</script>
<?php include_once('includes/footer.php'); ?>
</body>
</html> 