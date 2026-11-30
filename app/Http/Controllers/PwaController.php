<?php

namespace App\Http\Controllers;

use App\Business;
use App\Utils\BusinessTypes;
use App\Utils\PortalClinic;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * PosInnova as an app (PWA) for staff: installed on a phone, tablet or computer it opens in its own window
 * with its own icon. Each business installs as itself (?b={slug}): its name, the colour of its kind and its
 * logo as the app icon (made square here; initials on its colour when it has no logo). Without a business:
 * "I-NNOVA POS" with the I-NNOVA icon. The service worker (public/sw-staff.js) keeps nothing private: it
 * only shows the offline page when there is no connection.
 */
class PwaController extends Controller
{
    const SIZES = [180, 192, 512];

    public function manifest(Request $request)
    {
        $b = $this->business($request->query('b'));
        if ($b) {
            $type = BusinessTypes::of($b);
            $look = BusinessTypes::look($type);
            $name = $b->name;
            $short = mb_strlen($name) <= 14 ? $name : (Str::before($name, ' ') ?: Str::limit($name, 12, ''));
            $icons = [];
            foreach ([192, 512] as $s) {
                $icons[] = ['src' => url("app-icon/{$b->slug}/{$s}.png"), 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => 'any'];
                $icons[] = ['src' => url("app-icon/{$b->slug}/{$s}.png").'?mask=1', 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => 'maskable'];
            }
            $data = [
                'id' => url('/').'/?app='.$b->slug,
                'name' => $name,
                'short_name' => $short,
                'description' => __('bizlogin.title_for', ['business' => $name]),
                'start_url' => url('b/'.$b->slug).'?source=app',
                'theme_color' => $look['deep'],
                'icons' => $icons,
            ];
        } else {
            $data = [
                'id' => url('/').'/?app=pos',
                'name' => config('app.name', 'I-NNOVA POS'),
                'short_name' => 'I-NNOVA POS',
                'start_url' => url('login').'?source=app',
                'theme_color' => '#0f172a',
                'icons' => [
                    ['src' => asset('img/pwa-icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                    ['src' => asset('img/pwa-icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ],
            ];
        }
        $data += [
            'scope' => url('/').'/',
            'display' => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'background_color' => '#f4f6f9',
            'lang' => app()->getLocale(),
        ];

        return response()->json($data, 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** The business's app icon: its logo on a white square (room left for round masks), or its initials on its colour. */
    public function icon(Request $request, $slug, $size)
    {
        $size = (int) $size;
        $mask = $request->boolean('mask');   // for round / squircle masks: the logo kept inside the safe zone
        $b = $this->business($slug);
        if (! $b || ! in_array($size, self::SIZES, true)) {
            return redirect(asset('img/pwa-icon-'.($size >= 512 ? 512 : 192).'.png'));
        }
        $logo = $b->logo ? public_path('uploads/business_logos/'.$b->logo) : null;
        $logo = $logo && is_file($logo) ? $logo : null;
        $look = BusinessTypes::look(BusinessTypes::of($b));
        $key = md5(($logo ? $b->logo.filemtime($logo) : 'ini').'|'.$b->name.'|'.$look['brand'].'|v3');
        $dir = storage_path('app/pwa_icons');
        $kind = $size.($mask ? 'm' : '');
        $file = $dir.'/'.$b->id.'-'.$kind.'-'.$key.'.png';
        if (! is_file($file)) {
            if (! is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            foreach (glob($dir.'/'.$b->id.'-'.$kind.'-*.png') ?: [] as $old) {
                @unlink($old);
            }
            $png = $logo ? $this->logoIcon($logo, $size, $mask ? 0.72 : 0.9) : null;
            $png = $png ?: $this->initialsIcon($b->name, $look['brand'], $size);
            if (! $png) {
                return redirect(asset('img/pwa-icon-'.($size >= 512 ? 512 : 192).'.png'));
            }
            file_put_contents($file, $png);
        }

        return response()->file($file, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400']);
    }

    /** Shown by the service worker when there is no connection. */
    public function offline()
    {
        return response()->view('pwa.offline')->header('Cache-Control', 'no-store');
    }

    private function business($slug)
    {
        $slug = trim((string) $slug);
        if ($slug === '') {
            return null;
        }
        $b = Business::where('slug', $slug)->first();

        return $b && $b->is_active ? $b : null;
    }

    private function logoIcon($path, $size, $fill)
    {
        $src = @imagecreatefromstring((string) @file_get_contents($path));
        if (! $src) {
            return null;
        }
        // the empty margin around the logo (white, near-white or transparent) is cut, so the logo itself fills the icon
        foreach ([IMG_CROP_TRANSPARENT, IMG_CROP_WHITE] as $mode) {
            $cut = @imagecropauto($src, $mode);
            if ($cut && imagesx($cut) > 8 && imagesy($cut) > 8) {
                imagedestroy($src);
                $src = $cut;
            }
        }
        $near = @imagecropauto($src, IMG_CROP_THRESHOLD, 0.08, imagecolorallocate($src, 255, 255, 255));
        if ($near && imagesx($near) > 8 && imagesy($near) > 8) {
            imagedestroy($src);
            $src = $near;
        }
        $img = imagecreatetruecolor($size, $size);
        // the square takes the logo's own background (often an off-white box), so no box shows; white otherwise
        $c = imagecolorsforindex($src, imagecolorat($src, 0, 0));
        $light = $c['alpha'] < 64 && $c['red'] + $c['green'] + $c['blue'] > 690;
        imagefill($img, 0, 0, $light ? imagecolorallocate($img, $c['red'], $c['green'], $c['blue']) : imagecolorallocate($img, 255, 255, 255));
        $w = imagesx($src);
        $h = imagesy($src);
        $box = (int) round($size * $fill);
        $scale = min($box / $w, $box / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        imagealphablending($img, true);
        imagecopyresampled($img, $src, (int) (($size - $nw) / 2), (int) (($size - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagepng($img, null, 9);
        $out = ob_get_clean();
        imagedestroy($img);
        imagedestroy($src);

        return $out;
    }

    private function initialsIcon($name, $hex, $size)
    {
        $font = base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
        if (! is_file($font) || ! function_exists('imagettftext')) {
            return null;
        }
        $img = imagecreatetruecolor($size, $size);
        [$r, $g, $bl] = sscanf(ltrim($hex, '#'), '%02x%02x%02x');
        imagefill($img, 0, 0, imagecolorallocate($img, $r, $g, $bl));
        $text = PortalClinic::initials($name) ?: 'P';
        $pt = $size * (mb_strlen($text) > 1 ? 0.30 : 0.38);
        $bb = imagettfbbox($pt, 0, $font, $text);
        $tw = $bb[2] - $bb[0];
        $th = $bb[1] - $bb[7];
        imagettftext($img, $pt, 0, (int) (($size - $tw) / 2 - $bb[0]), (int) (($size + $th) / 2 - $bb[1]), imagecolorallocate($img, 255, 255, 255), $font, $text);
        ob_start();
        imagepng($img, null, 9);
        $out = ob_get_clean();
        imagedestroy($img);

        return $out;
    }
}
