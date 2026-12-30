<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

use App\Models\Portrait;
use Illuminate\Support\Facades\Auth;

use Illuminate\Support\Facades\Storage;



class PortraitController extends Controller
{
    public function index()
    {
        $portraits = Portrait::latest()->get();
        return view('dashboard', compact('portraits'));
    }


    public function store(Request $request)
{
    $request->validate([
        'portrait' => 'required|image|max:30720',
        'price' => 'required|numeric|min:0',
    ]);

    $imagePath = $request->file('portrait')->store('portraits', 'public');
    $prices = [
        'KES' => [
            'tier1' => (float) $request->price,
            'tier2' => (float) config('pricing.currencies.KES.portraits.tier2'),
        ],
    ];

    // Save DB entry
    Portrait::create([
        'image_path' => $imagePath,
        'prices' => $prices,
    ]);

    return redirect()->route('admin.dashboard')->with('success', 'Portrait uploaded!');
}


 public function update(Request $request, Portrait $portrait)
    {
        $request->validate([
            'price' => 'required|numeric|min:0',
        ]);

        $prices = $portrait->prices ?? [];
        $prices['KES']['tier1'] = (float) $request->price;
        $portrait->update(['prices' => $prices]);

        return redirect()->route('admin.dashboard')->with('success', 'Portrait updated!');
    }

    public function destroy(Portrait $portrait)
    {
        Storage::disk('public')->delete($portrait->image_path);
        $portrait->delete();

        return redirect()->route('admin.dashboard')->with('success', 'Portrait deleted!');
    }
}
