<?php
return [
    'url'            => getenv('SUPABASE_URL') ?: 'https://fgliuztmcniiftqprnck.supabase.co',
    'key'            => getenv('SUPABASE_KEY') ?: '',
    'bucket'         => getenv('SUPABASE_BUCKET') ?: 'room-images',
    'profile_bucket' => getenv('SUPABASE_PROFILE_BUCKET') ?: 'profile-photos',
];