<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Manual\ManualLibrary;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the User Manual's screenshots, which live outside public/. A file is
 * only served when a guide the user may open shows it.
 */
class ManualImageController extends Controller
{
    public function __invoke(Request $request, ManualLibrary $library, string $image): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();
        $path = config('manual.images').'/'.$image;

        abort_unless(
            preg_match('/^[a-z0-9][a-z0-9_-]*\.(png|jpe?g|webp)$/i', $image) === 1
                && $library->allowsImage($user, $image)
                && is_file($path),
            404,
        );

        $response = new BinaryFileResponse($path, headers: ['X-Content-Type-Options' => 'nosniff'], public: false);

        return $response->setPrivate()->setMaxAge(3600);
    }
}
