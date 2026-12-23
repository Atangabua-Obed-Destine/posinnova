<?php

namespace App\Utils;

use Carbon\Carbon;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Entities\SuperadminCoupon;

/**
 * PosInnova: what a business may subscribe to, and for how much. The one place that decides it: the pay page, the
 * payment gateways and Mobile Money all ask here, so a price, a coupon or a package sent by the browser is never
 * believed.
 */
class SubscriptionOffer
{
    /**
     * @param  Package|int|null  $package
     * @return array{ok:bool, message:?string, package:?Package, price:float, original:float, discount:float, code:?string, coupon:array{status:string,msg:string}}
     */
    public static function for($package, $business_id, $code = null, $is_superadmin = false)
    {
        $package = is_object($package) ? $package : Package::active()->find((int) $package);
        $o = ['ok' => false, 'message' => null, 'package' => $package, 'price' => 0.0, 'original' => 0.0, 'discount' => 0.0, 'code' => null, 'coupon' => ['status' => '', 'msg' => '']];
        if (! $package || ! $package->is_active || $package->trashed()) {
            return array_merge($o, ['message' => __('superadmin::lang.not_allowed_for_package')]);
        }
        $o['original'] = $o['price'] = (float) $package->price;
        if (! $is_superadmin) {
            $only = json_decode((string) $package->businesses, true);
            if ($package->is_private == 1 || (is_array($only) && ! in_array($business_id, $only))) {
                return array_merge($o, ['message' => __('superadmin::lang.not_allowed_for_package')]);
            }
        }
        // a plan someone may take once: a refused request does not count, a waiting or approved one does
        if ($package->is_one_time && Subscription::where('business_id', $business_id)->where('package_id', $package->id)->whereIn('status', ['approved', 'waiting'])->exists()) {
            return array_merge($o, ['message' => __('superadmin::lang.maximum_subscription_limit_exceed')]);
        }
        // Business Lite does not have everything: a business that already uses more is told before it pays
        if (! $is_superadmin && $why = PlanLevel::misfit($package, $business_id)) {
            return array_merge($o, ['message' => $why]);
        }
        $o['ok'] = true;

        $code = trim((string) $code);
        if ($code !== '') {
            [$coupon, $refusal] = self::coupon($code, $package->id, $business_id);
            if ($refusal) {
                $o['coupon'] = ['status' => 'danger', 'msg' => $refusal];
            } else {
                $off = $coupon->discount_type === 'percentage' ? $o['original'] * ((float) $coupon->discount / 100) : (float) $coupon->discount;
                $o['discount'] = min($o['original'], max(0, $off));
                $o['price'] = round($o['original'] - $o['discount'], 4);
                $o['code'] = $coupon->coupon_code;
                $o['coupon'] = ['status' => 'success', 'msg' => 'successfull'];
            }
        }

        return $o;
    }

    /** @return array{0:?SuperadminCoupon, 1:?string} the coupon, or why it cannot be used */
    private static function coupon($code, $package_id, $business_id)
    {
        $c = SuperadminCoupon::where('coupon_code', $code)->first();
        if (! $c) {
            return [null, __('superadmin::lang.invalid_coupon')];
        }
        if ($c->is_active != 1) {
            return [null, __('superadmin::lang.coupon_is_deactive')];
        }
        $packages = json_decode((string) $c->applied_on_packages, true);
        if (is_array($packages) && ! in_array($package_id, $packages)) {
            return [null, __('superadmin::lang.coupon_not_matched_with_package')];
        }
        $businesses = json_decode((string) $c->applied_on_business, true);
        if (is_array($businesses) && ! in_array($business_id, $businesses)) {
            return [null, __('superadmin::lang.coupon_not_matched_with_business')];
        }
        if (! empty($c->expiry_date) && Carbon::parse($c->expiry_date)->endOfDay()->isPast()) {
            return [null, __('superadmin::lang.coupon_expired')];
        }

        return [$c, null];
    }
}
