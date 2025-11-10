<?php

namespace App\Http\Controllers;

use App\Events\ProgressEvent;
use App\Http\Resources\UploadResource;
use App\Jobs\UploadJob;
use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class UploadController extends Controller
{
    public function create()
    {
        return view('upload');
    }

    public function store(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:csv',
        ]);

        $file = $request->file('file');

        // Store the file permanently so the queue job can access it
        $storedPath = $file->store('uploads', 'local');
        $fullPath = Storage::path($storedPath);

        try {
            $upload = Upload::create([
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $storedPath,
                'status' => 'pending',
            ]);

            if (!$upload?->id) {
                event(new ProgressEvent([
                    'type' => 'upload_failed',
                    'message' => 'Upload failed, please try again',
                ], null));

                return response()->json([
                    'success' => false,
                    'message' => 'Upload failed, please try again',
                ], 500);
            }

            dispatch(new UploadJob($fullPath, $upload->id))->afterCommit()->onQueue('upload');

            event(new ProgressEvent([
                'type' => 'upload_initiated',
                'data' => UploadResource::make($upload)->toArray($request),
                'message' => 'Upload initiated',
                'upload_id' => $upload->id,
            ], $upload->id));

            return response()->json([
                'success' => true,
                'message' => 'Upload initiated',
                'upload' => UploadResource::make($upload)->toArray($request),
                'upload_id' => $upload->id,
            ], 200);

        } catch (\Throwable $th) {
            event(new ProgressEvent([
                'type' => 'upload_failed',
                'message' => 'Upload failed: ' . $th->getMessage(),
            ], null));

            return response()->json([
                'success' => false,
                'message' => 'Upload failed: ' . $th->getMessage(),
            ], 500);
        }
    }
}
