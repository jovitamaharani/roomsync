<?php
class HomeController
{
    public function index()
    {
        $user = Auth::user();
        if ($user['role'] == 'Mahasiswa' || $user['role'] == 'Organisasi' || $user['role'] == 'Ketua Kelas') {
            require_once "app/Views/user/dashboard/index.php";
        } else {
            require_once "app/Views/admin/overview/index.php";
        }
    }

    public function __construct()
    {
        Auth::requireRole(['Admin', 'Mahasiswa', 'Organisasi', 'Ketua Kelas']);
        $database = new Database();
        $db = $database->getConnection();
    }

}