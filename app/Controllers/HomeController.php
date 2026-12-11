<?php
class HomeController
{
    public function index()
    {
        $user = Auth::user();
        if (in_array($user['role'] ?? '', ['Organisasi', 'Ketua Kelas'], true)) {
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