<?php
class User {
    private string $username;
    private string $role;

    public function __construct(string $username, string $role = 'User') {
        $this->username = $username;
        $this->role     = $role;
    }

    public function getUsername(): string {
        return $this->username;
    }

    public function getRole(): string {
        return $this->role;
    }

    public function getInfo(): string {
        return "Pengguna: {$this->username} | Role: {$this->role}";
    }
}
?>