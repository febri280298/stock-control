<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PartController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\PoController;
use App\Http\Controllers\Api\ActivityLogController;
use App\Http\Controllers\SuratJalanController;
use App\Http\Controllers\TagLabelController;
USE App\Http\Controllers\Api\PoLinkController;
use App\Http\Controllers\Api\UserController;

// Public
Route::post('/auth/login', [AuthController::class, 'login']);
Route::get('/health', fn() => response()->json(['status' => 'ok']));

// Protected
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);

    // Boleh diakses semua role yang login (baca data)
    Route::get('/parts', [PartController::class, 'index']);
    Route::get('/po', [PoController::class, 'index']);
    Route::get('/po/{id}', [PoController::class, 'show']);
    Route::get('/po/{id}/pending-surat-jalan', [SuratJalanController::class, 'pendingSuratJalan']);
    Route::get('/transactions', [TransactionController::class, 'index']);
    Route::get('/transactions/chart', [TransactionController::class, 'chart']);
    Route::post('/transactions', [TransactionController::class, 'store']);
    Route::post('/surat-jalan', [SuratJalanController::class, 'generate']);
    Route::post('/transactions/plants', [TransactionController::class, 'plants']);

    // Approve QC: admin, marketing, pcd (role "user" biasa tidak boleh)
    Route::middleware('role:admin,marketing,pcd')->group(function () {
        Route::post('/transactions/{id}/approve-qc', [TransactionController::class, 'approveQc']);
    });

    // Khusus admin & pcd -> kelola master data part (nambah, edit, hapus, import part baru)
    Route::middleware('role:admin,pcd,marketing')->group(function () {
        Route::post('/parts', [PartController::class, 'store']);
        Route::put('/parts/{id}', [PartController::class, 'update']);
        Route::delete('/parts/{id}', [PartController::class, 'destroy']);
        Route::post('/parts/import', [PartController::class, 'import']);
        Route::delete('/transactions/{id}', [TransactionController::class, 'destroy']);
    });

    // Khusus admin & marketing -> kelola harga
    Route::middleware('role:admin,marketing')->group(function () {
        Route::put('/parts/{id}/price', [PartController::class, 'updatePrice']);
        Route::post('/parts/import-price', [PartController::class, 'importPrice']);
    });

    // Admin, marketing & pcd -> bikin PO baru & kelola item PO
    Route::middleware('role:admin,marketing,pcd')->group(function () {
        Route::post('/po', [PoController::class, 'store']);
        Route::post('/po/{id}/items', [PoController::class, 'addItem']);
        Route::put('/po/{id}/items/{itemId}/add-qty', [PoController::class, 'addQty']);
        Route::delete('/po/{id}/items/{itemId}', [PoController::class, 'removeItem']);
    });

    // approve() ga dipasangin middleware role di sini, karena role yang diizinkan
    // beda-beda tergantung TAHAP approval-nya (mkt1 -> pcd -> mkt2) — itu tetap dicek
    // secara dinamis di dalam PoController@approve.
    Route::post('/po/{id}/approve', [PoController::class, 'approve']);

    // Khusus admin -> lihat & download audit trail
    Route::middleware('role:admin')->group(function () {
        Route::get('/activity-logs', [ActivityLogController::class, 'index']);
        Route::get('/activity-logs/export', [ActivityLogController::class, 'export']);
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{id}', [UserController::class, 'update']);
        Route::post('/users/{id}/reset-password', [UserController::class, 'resetPassword']);
        Route::post('/users/{id}/toggle-active', [UserController::class, 'toggleActive']);
    });

     // Admin, pcd & marketing -> cuma LIHAT history surat jalan (baca saja)
    Route::middleware('role:admin,pcd,marketing')->group(function () {
        Route::get('/surat-jalan', [SuratJalanController::class, 'index']);
        Route::get('/surat-jalan/{id}/download', [SuratJalanController::class, 'download']);
    });

    // Khusus admin & pcd -> ubah data surat jalan
    Route::middleware('role:admin,pcd')->group(function () {
        Route::put('/surat-jalan/{id}', [SuratJalanController::class, 'update']);
        Route::put('/surat-jalan/{id}/returned', [SuratJalanController::class, 'markReturned']);
        Route::delete('/surat-jalan/{id}/returned', [SuratJalanController::class, 'unmarkReturned']);
        Route::delete('/surat-jalan/{id}', [SuratJalanController::class, 'destroy']);
        Route::get('/surat-jalan/{id}/label-info', [TagLabelController::class, 'info']);
        Route::post('/surat-jalan/{id}/label', [TagLabelController::class, 'generate']);
        Route::post('/parts/{id}/restore', [PartController::class, 'restore']);
        Route::get('/surat-jalan/{id}/link-po-preview', [PoLinkController::class, 'preview']);
        Route::post('/surat-jalan/{id}/link-po', [PoLinkController::class, 'link']);
        Route::put('/po/{id}/items/{itemId}/revise-qty', [PoController::class, 'reviseQty']);
        Route::get('/po/{id}/label-info', [TagLabelController::class, 'poInfo']);
        Route::post('/po/{id}/label', [TagLabelController::class, 'poGenerate']);
        Route::post('/po/{id}/bulk-out', [PoController::class, 'bulkOut']);
    });
});