<?php
$email = "  John@Mail.Com ";

$email = trim($email);
$email = strtolower($email);

echo $email . "<br>";
echo strlen($email) . "<br>";

$bagian = explode("@", $email);
print_r($bagian);
?>