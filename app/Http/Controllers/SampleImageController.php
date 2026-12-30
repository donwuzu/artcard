<?php

namespace App\Http\Controllers;

use App\Models\SampleImage;
use Illuminate\Http\Request;

use Illuminate\Support\Facades\Storage;

class SampleImageController extends Controller
{

    public function index()
{
    $sampleImages = SampleImage::latest()->paginate(50);

    return view('sample-images.index', compact('sampleImages'));
}

    public function dashboard()
    {
        $sampleImages = SampleImage::latest()->get();
        return view('admin.sample-images.dashboard', compact('sampleImages'));
    }

   public function store(Request $request)
{
    $request->validate([
        'image' => 'required|image|max:30720',
        // 'price' => 'required|numeric|min:0',
    ]);

    $imagePath = $request->file('image')->store('sample_images', 'public');

    // Save relative path in DB
    SampleImage::create([
        'image_path' => $imagePath,
        // 'price' => $request->price,
    ]);

    return redirect()
        ->route('admin.sample-images.dashboard')
        ->with('success', 'Sample image uploaded');
}



    public function destroy(SampleImage $sampleImage)
    {
        Storage::disk('public')->delete($sampleImage->image_path);
        $sampleImage->delete();

        return back()->with('success', 'Sample image deleted');
    }
}
