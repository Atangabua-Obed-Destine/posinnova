<?php

namespace App\Http\Controllers;

use App\Business;
use App\Utils\BusinessHost;
use App\Utils\BusinessTypes;
use Illuminate\Http\Request;

/**
 * Superadmin: a business's own domain name (pharmacieespoir.com) instead of its sub-address. The superadmin
 * types it here and gives the business the DNS records shown; the server's script
 * (/usr/local/sbin/posinnova-domain-certs, every 10 minutes) gets the certificate once the DNS points to the
 * server, and the business then opens at its domain (its sub-address leads there).
 */
class BusinessDomainController extends Controller
{
    public function index()
    {
        $ip = BusinessHost::serverIp();
        $states = BusinessHost::domainStates();
        $rows = [];
        foreach (Business::orderBy('name')->get(['id', 'name', 'slug', 'is_active', 'custom_domain', 'business_type', 'enabled_modules']) as $b) {
            $slug = $b->slug ?: null;
            $row = [
                'id' => $b->id,
                'name' => $b->name,
                'active' => (bool) $b->is_active,
                'type' => BusinessTypes::of($b),
                'domain' => $b->custom_domain,
                'address' => $slug ? (BusinessHost::url($slug, '/') ?: route('business.login', $slug)) : null,
                'state' => null,
                'records' => [],
                'note' => null,
            ];
            if ($b->custom_domain) {
                $names = BusinessHost::namesFor($b->custom_domain);
                $all_ok = true;
                foreach ($names as $i => $n) {
                    $now = BusinessHost::resolve($n);
                    $ok = $ip !== '' && in_array($ip, $now, true);
                    $all_ok = $all_ok && ($ok || $i > 0);
                    $row['records'][] = [
                        'name' => $n,
                        'host' => $this->hostLabel($n, $b->custom_domain),
                        'value' => $ip,
                        'now' => $now,
                        'ok' => $ok,
                        'optional' => $i > 0,
                    ];
                }
                $st = $states[$b->custom_domain] ?? null;
                if (BusinessHost::domainCovered($b->custom_domain) && $st && $st['state'] === 'live') {
                    $row['state'] = 'live';
                } elseif (! $row['records'][0]['ok']) {
                    $row['state'] = 'dns';
                } elseif ($st && $st['state'] === 'failed') {
                    $row['state'] = 'failed';
                    $row['note'] = $st['note'];
                } elseif (BusinessHost::domainCovered($b->custom_domain) && ! is_file(storage_path(BusinessHost::DOMAINS_COVERED))) {
                    $row['state'] = 'live';   // no server script here (a developer's PC): ready as soon as the DNS is
                } else {
                    $row['state'] = 'cert';
                }
                $row['link'] = $row['state'] === 'live' && $slug ? BusinessHost::domainUrl($slug, '/') : null;
            }
            $rows[] = $row;
        }

        return view('business_domains.index', [
            'rows' => $rows,
            'ip' => $ip,
            'on' => BusinessHost::base() !== '',
        ]);
    }

    public function save(Request $request, $id)
    {
        $b = Business::findOrFail($id);
        [$domain, $err] = BusinessHost::normalizeDomain($request->input('domain'));
        if ($err) {
            return back()->withInput()->with('status', ['success' => 0, 'msg' => __('domains.'.$err)]);
        }
        if ($domain && Business::where('custom_domain', $domain)->where('id', '!=', $b->id)->exists()) {
            return back()->withInput()->with('status', ['success' => 0, 'msg' => __('domains.err_taken')]);
        }
        if ($domain && ! $b->slug) {
            BusinessTypes::ensureSlug($b);
        }
        Business::where('id', $b->id)->update(['custom_domain' => $domain]);
        BusinessHost::forgetDomains();

        return redirect()->action([self::class, 'index'])->withFragment('dm_'.$b->id)->with('status', [
            'success' => 1,
            'msg' => $domain ? __('domains.saved', ['domain' => $domain, 'name' => $b->name]) : __('domains.removed', ['name' => $b->name]),
        ]);
    }

    /** The "Host" a DNS screen asks for: "@" for the domain itself, else the part before it. */
    private function hostLabel($name, $domain)
    {
        if (count(BusinessHost::namesFor($domain)) > 1) {
            return $name === $domain ? '@' : 'www';   // a bare domain and its www.
        }
        // pos.theirsite.com -> "pos" (pos.shop.theirsite.co.cm -> "pos.shop")
        $labels = explode('.', $name);
        $keep = (count($labels) >= 4 && strlen(end($labels)) === 2 && in_array($labels[count($labels) - 2], ['co', 'com', 'net', 'org', 'gov', 'edu', 'ac'], true)) ? 3 : 2;

        return implode('.', array_slice($labels, 0, max(1, count($labels) - $keep)));
    }
}
