<?php
require 'config.php';
verificarLogado();

// Considera se o admin está visualizando a pasta de outro aluno
$pastaAtual = (isset($_SESSION['pasta_raiz_temp'])) ? $_SESSION['pasta_raiz_temp'] : $_SESSION['pasta_raiz'];
$baseDir = realpath("uploads/" . $pastaAtual . "/");

// 1. Download de Arquivo Individual
if (isset($_GET['file'])) {
    $fileReq = str_replace(['..', './'], '', $_GET['file']);
    $fullPath = realpath("uploads/" . $pastaAtual . "/" . $fileReq);

    if ($fullPath && file_exists($fullPath) && is_file($fullPath) && strpos($fullPath, $baseDir) === 0) {
        $filename = basename($fullPath);
        header('Content-Description: File Transfer');
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . filesize($fullPath));
        readfile($fullPath);
        exit;
    }
}

// 2. Download de Pasta Compactada (ZIP)
if (isset($_GET['folder'])) {
    $folderName = str_replace(['..', './'], '', $_GET['folder']);
    $folderPath = realpath("uploads/" . $pastaAtual . "/" . $folderName);

    if ($folderPath && is_dir($folderPath) && strpos($folderPath, $baseDir) === 0) {
        $zipName = "projeto_" . basename($folderPath) . ".zip";
        $zipPath = sys_get_temp_dir() . '/' . uniqid('zip_') . '_' . $zipName;

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === TRUE) {
            $files = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($folderPath),
                RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $name => $file) {
                if (!$file->isDir()) {
                    $filePath = $file->getRealPath();
                    $relativePath = substr($filePath, strlen($folderPath) + 1);
                    $zip->addFile($filePath, $relativePath);
                }
            }
            $zip->close();

            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $zipName . '"');
            header('Content-Length: ' . filesize($zipPath));
            readfile($zipPath);
            @unlink($zipPath);
            exit;
        }
    }
}

header("Location: home.php");
exit;