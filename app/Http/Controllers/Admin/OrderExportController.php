<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\OrderSnapshotExportService;
use Symfony\Component\HttpFoundation\Response;

final class OrderExportController extends Controller
{
    public function pdf(Order $order, OrderSnapshotExportService $exports): Response
    {
        $this->authorizeView();
        return response($exports->pdf($order),200,[
            'Content-Type'=>'application/pdf',
            'Content-Disposition'=>'attachment; filename="'.$this->filename($order).'.pdf"',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }

    public function items(Order $order, OrderSnapshotExportService $exports): Response
    {
        $this->authorizeView();
        return response()->streamDownload(function () use ($order,$exports): void {
            $stream=fopen('php://output','wb');
            if ($stream===false) return;
            try { $exports->csv($order,$stream); } finally { fclose($stream); }
        },$this->filename($order).'-items.csv',[
            'Content-Type'=>'text/csv; charset=UTF-8',
            'Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff',
        ]);
    }

    private function authorizeView(): void
    {
        abort_unless(auth('admin')->user()?->canAdmin('orders.view'),403);
    }

    private function filename(Order $order): string
    {
        return 'Order-'.(preg_replace('/[^A-Za-z0-9_-]/','_', (string)$order->order_number) ?: (string)$order->id);
    }
}
