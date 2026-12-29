<?php

namespace App\Http\Controllers;

class AdminNotifikasiController extends Controller
{
    // ==================== ADMIN: DAFTAR NOTIFIKASI ====================
    public function index()
    {
        $notifications = auth()->user()->notifications()
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return view('admin.notifikasi.index', compact('notifications'));
    }

    // ==================== ADMIN: JUMLAH BELUM DIBACA (untuk badge nav) ====================
    public function unreadCount()
    {
        return response()->json([
            'count' => auth()->user()->unreadNotifications()->count(),
        ]);
    }

    // ==================== ADMIN: TANDAI SATU NOTIFIKASI DIBACA ====================
    public function markRead($id)
    {
        auth()->user()->unreadNotifications()
            ->where('id', $id)
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    // ==================== ADMIN: TANDAI SEMUA DIBACA ====================
    public function readAll()
    {
        auth()->user()->unreadNotifications()
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }
}
