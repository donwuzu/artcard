<?php

namespace App\Http\Controllers;

use App\Models\Decor;
use App\Models\DecorOrder;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DecorController extends Controller
{
    public function index()
    {
        $decors = Decor::latest()->paginate(50);

        return view('decor', [
            'decors' => $decors,
            'showDiscountBanner' => true
        ]);
    }

      public function dashboard()
    {
        $decors = Decor::latest()->get();
        return view('decor.dashboard', compact('decors'));
    }
    public function store(Request $request)
{
    $request->validate([
        'decor' => 'required|image|max:30720',
        'price' => 'required|numeric|min:0',
    ]);

    $imagePath = $request->file('decor')->store('portraits', 'public');
    $prices = [
        'KES' => [
            'tier1' => (float) $request->price,
            'tier2' => (float) config('pricing.currencies.KES.decors.tier2'),
        ],
    ];

    Decor::create([
        'image_path' => $imagePath,
        'prices' => $prices,
    ]);

    return redirect()->route('admin.decors.dashboard')->with('success', 'decor uploaded!');
}

}
