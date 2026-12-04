<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Inventory;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PosScanController
 *
 * Free Barcode Decoding API for Iriun Webcam live camera frames on /pos:
 *  - POST /api/intellishop/pos/barcode/decode
 */
class PosScanController extends Controller
{
    /**
     * POST /api/intellishop/pos/barcode/decode
     * Extracts a retail product barcode from a live Iriun Webcam frame (JPEG/PNG)
     * via the free ZXing Barcode Decoder API (https://zxing.org/w/decode),
     * ignores non-product QR URLs (e.g. BSTI certification QR codes),
     * and resolves the product + live branch stock in IntelliShop.
     */
    public function decodeFrame(Request $request): JsonResponse
    {
        $user = $request->user();
        $branchId = $request->filled('branch_id')
            ? (int) $request->input('branch_id')
            : ($user?->branch_id ?: (int) (Branch::where('status', 'active')->value('id') ?? 1));

        if ($user && !$user->isSuperAdmin() && !$user->isAdmin() && $user->branch_id) {
            $branchId = (int) $user->branch_id;
        }

        $imageBinary = null;
        $filename = 'frame.jpg';

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $file = $request->file('image');
            $imageBinary = file_get_contents($file->getRealPath());
            $filename = $file->getClientOriginalName() ?: 'frame.jpg';
        } elseif (is_string($request->input('image_data'))) {
            $raw = trim((string) $request->input('image_data'));
            if (preg_match('/^data:image\/(png|jpe?g|webp);base64,(.+)$/i', $raw, $m)) {
                $ext = strtolower($m[1]) === 'png' ? 'png' : 'jpg';
                $filename = "frame.{$ext}";
                $decodedBytes = base64_decode($m[2], true);
                if ($decodedBytes !== false) {
                    $imageBinary = $decodedBytes;
                }
            }
        }

        if (!$imageBinary || strlen($imageBinary) < 100) {
            return response()->json([
                'decoded' => false,
                'message' => 'A valid camera frame image is required.',
            ], 422);
        }

        $barcode = null;
        $format = null;

        try {
            $response = Http::timeout(8)
                ->attach('f', $imageBinary, $filename)
                ->post('https://zxing.org/w/decode');

            if ($response->successful()) {
                $body = $response->body();
                if (preg_match('/<td>Raw text<\/td>\s*<td><pre>(.*?)<\/pre><\/td>/s', $body, $textMatch)) {
                    $candidate = trim(html_entity_decode($textMatch[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                    // Ignore QR certification URLs (e.g., BSTI QR codes printed beside retail barcodes)
                    if ($candidate !== '' && !preg_match('/^https?:\/\//i', $candidate)) {
                        $barcode = $candidate;
                    }
                }
                if (preg_match('/<td>Barcode format<\/td>\s*<td>(.*?)<\/td>/s', $body, $fmtMatch)) {
                    $format = trim(strip_tags($fmtMatch[1]));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Free ZXing barcode decode API error: ' . $e->getMessage());
            return response()->json([
                'decoded' => false,
                'barcode' => null,
                'decoder' => 'zxing_free_api',
                'error' => 'Barcode decoder API temporarily unreachable.',
            ], 502);
        }

        if ($barcode === null) {
            return response()->json([
                'decoded' => false,
                'barcode' => null,
                'format' => null,
                'decoder' => 'zxing_free_api',
                'found' => false,
                'product' => null,
            ]);
        }

        $product = Product::query()
            ->where('status', 'active')
            ->where(function ($q) use ($barcode) {
                $q->where('barcode', $barcode)
                    ->orWhere('sku', $barcode);
            })
            ->first(['id', 'name', 'sku', 'barcode', 'selling_price']);

        $productPayload = null;
        if ($product) {
            $onHand = (int) (Inventory::query()
                ->where('branch_id', $branchId)
                ->where('product_id', $product->id)
                ->value('quantity_available') ?? 0);

            $productPayload = [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'selling_price' => (float) $product->selling_price,
                'on_hand' => $onHand,
            ];
        }

        return response()->json([
            'decoded' => true,
            'barcode' => $barcode,
            'format' => $format,
            'decoder' => 'zxing_free_api',
            'found' => $productPayload !== null,
            'product' => $productPayload,
        ]);
    }
}
