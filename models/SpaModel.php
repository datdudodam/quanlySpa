<?php
class SpaModel {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }

    private function checkConnection() {
        if ($this->conn->connect_error) {
            throw new Exception("Kết nối thất bại: " . $this->conn->connect_error);
        }
    }

    public function getAllSpas() {
        $this->checkConnection();
        $sql = "SELECT * FROM spa";
        $result = $this->conn->query($sql);
        $spas = [];
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $spas[] = $row;
            }
        }
        return $spas;
    }

    public function getAllBranches() {
        $this->checkConnection();
        $sql = "SELECT * FROM branch";
        $result = $this->conn->query($sql);
        $branches = [];
        if ($result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $branches[] = $row;
            }
        }
        return $branches;
    }

    public function addSpa($name, $address, $phone, $email) {
        $this->checkConnection();
        $name = $this->conn->real_escape_string($name);
        $address = $this->conn->real_escape_string($address);
        $phone = $this->conn->real_escape_string($phone);
        $email = $this->conn->real_escape_string($email);
        $sql = "INSERT INTO spa (name, address, phone, email, is_locked) VALUES ('$name', '$address', '$phone', '$email', 0)";
        return $this->conn->query($sql) === true;
    }

    public function addBranch($spa_id, $name, $address, $phone, $email) {
        $this->checkConnection();
        $spa_id = (int)$spa_id;
        $name = $this->conn->real_escape_string($name);
        $address = $this->conn->real_escape_string($address);
        $phone = $this->conn->real_escape_string($phone);
        $email = $this->conn->real_escape_string($email);
        $sql = "INSERT INTO branch (spa_id, name, address, phone, email, is_locked) VALUES ($spa_id, '$name', '$address', '$phone', '$email', 0)";
        return $this->conn->query($sql) === true;
    }

    public function updateSpa($spa_id, $name, $address, $phone, $email) {
        $this->checkConnection();
        $spa_id = (int)$spa_id;
        $name = $this->conn->real_escape_string($name);
        $address = $this->conn->real_escape_string($address);
        $phone = $this->conn->real_escape_string($phone);
        $email = $this->conn->real_escape_string($email);
        $sql = "UPDATE spa SET name='$name', address='$address', phone='$phone', email='$email' WHERE spa_id=$spa_id";
        return $this->conn->query($sql) === true;
    }

    public function updateBranch($branch_id, $spa_id, $name, $address, $phone, $email) {
        $this->checkConnection();
        $branch_id = (int)$branch_id;
        $spa_id = (int)$spa_id;
        $name = $this->conn->real_escape_string($name);
        $address = $this->conn->real_escape_string($address);
        $phone = $this->conn->real_escape_string($phone);
        $email = $this->conn->real_escape_string($email);
        $sql = "UPDATE branch SET spa_id=$spa_id, name='$name', address='$address', phone='$phone', email='$email' WHERE branch_id=$branch_id";
        return $this->conn->query($sql) === true;
    }

    public function deleteSpa($spa_id) {
        $this->checkConnection();
        $spa_id = (int)$spa_id;
        $sql = "DELETE FROM spa WHERE spa_id=$spa_id";
        return $this->conn->query($sql) === true;
    }

    public function deleteBranch($branch_id) {
        $this->checkConnection();
        $branch_id = (int)$branch_id;
        $sql = "DELETE FROM branch WHERE branch_id=$branch_id";
        return $this->conn->query($sql) === true;
    }

    public function toggleSpaLock($spa_id, $is_locked) {
        $this->checkConnection();
        $spa_id = (int)$spa_id;
        $is_locked = (int)$is_locked;
        $sql = "UPDATE spa SET is_locked=$is_locked WHERE spa_id=$spa_id";
        return $this->conn->query($sql) === true;
    }

    public function toggleBranchLock($branch_id, $is_locked) {
        $this->checkConnection();
        $branch_id = (int)$branch_id;
        $is_locked = (int)$is_locked;
        $sql = "UPDATE branch SET is_locked=$is_locked WHERE branch_id=$branch_id";
        return $this->conn->query($sql) === true;
    }
}
?>