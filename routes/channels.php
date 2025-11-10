<?php

use Illuminate\Support\Facades\Broadcast;

// Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
//     return (int) $user->id === (int) $id;
// });


// Allow all users to access upload channels
// No auth at this time
Broadcast::channel('upload.{uploadId}', function ($user, $uploadId) {
    return ['id' => $uploadId];
});

Broadcast::channel('upload.global', function ($user) {
    // Allow all users to listen to global upload events
    return true;
});
