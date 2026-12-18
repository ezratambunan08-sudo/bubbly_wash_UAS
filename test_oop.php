<?php
require_once 'classes.php';

// Membuat objek dari class User
$user1 = new User("ezra", "Admin");
$user2 = new User("budi", "User");

echo "<h2>Uji Coba OOP (Object-Oriented Programming)</h2>";
echo $user1->getInfo() . "<br>";
echo $user2->getInfo() . "<br>";
?>