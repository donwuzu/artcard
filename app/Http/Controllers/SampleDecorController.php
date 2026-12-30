<?php

namespace App\Http\Controllers;

use App\Models\SampleDecor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SampleDecorController extends Controller
{
    /**
     * Public guest page
     */
    public function index()
    {
        $sampleClocks = SampleDecor::latest()->paginate(50);

        return view('sample-clocks.index', compact('sampleClocks'));
    }

    /**
     * Admin dashboard
     */
    public function dashboard()
    {
        $sampleClocks = SampleDecor::latest()->get();

        return view('admin.sample-clocks.dashboard', compact('sampleClocks'));
    }

    /**
     * Store clock image
     */
    public function store(Request $request)
    {
        $request->validate([
            'image' => 'required|image|max:30720',
            // 'price' => 'required|numeric|min:0',
        ]);

        $imagePath = $request->file('image')->store('sample_clocks', 'public');

        // Save relative path
        SampleDecor::create([
            'image_path' => $imagePath,
            // 'price' => $request->price,
        ]);

        return redirect()
            ->route('admin.sample-clocks.dashboard')
            ->with('success', 'Sample clock uploaded');
    }

    /**
     * Delete clock
     */
    public function destroy(SampleDecor $sampleDecor)
    {
        Storage::disk('public')->delete($sampleDecor->image_path);
        $sampleDecor->delete();

        return back()->with('success', 'Sample decor deleted');
    }
}
