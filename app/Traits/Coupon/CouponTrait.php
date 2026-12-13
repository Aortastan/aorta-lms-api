<?php
namespace App\Traits\Coupon;
use App\Models\ClaimedCoupon;
use App\Models\Coupon;
use DateTime;
use DateInterval;
use App\Traits\Package\PackageTrait;
use App\Models\PaymentGatewaySetting;
use App\Models\Category;
trait CouponTrait
{
    use PackageTrait;

    public function checkCoupon($code="", $user="")
    {
        try{
            $coupon = Coupon::where([
                'code' => $code,
            ])->first();

            if($coupon == null){
                throw new \Exception("Coupon not found");
            }

            $checkClaimedCoupon = ClaimedCoupon::where('is_used', 1)->where([
                'coupon_uuid' => $coupon->uuid,
                'user_uuid' => $user->uuid,
            ])->first();

            if($checkClaimedCoupon){
                throw new \Exception("You've already redeemed this coupon");
            }

            if($coupon->type_limit == 1){
                // check limit
                $checkClaimedCoupon = ClaimedCoupon::where('is_used', 1)->where([
                    'coupon_uuid' => $coupon->uuid,
                ])->count();
                if($checkClaimedCoupon >= $coupon->limit){
                    throw new \Exception("The coupon has run out of limit");
                }
            }
            if($coupon->type_limit == 2){
                $today = new DateTime();
                $expiredDate = DateTime::createFromFormat('Y-m-d H:i:s', $coupon->expired_date);

                if ($today > $expiredDate) {

                    throw new \Exception("The coupon has expired");
                }
            }

            $discount = $coupon->discount;
            $amount = $coupon->price;

            return
            [
                'success' => true,
                'coupon_uuid'=>$coupon->uuid,
                'type_coupon' => $coupon->type_coupon,
                'discount_percentage' => $discount,
                'amount' => $amount,
            ];

            if($coupon->type_coupon == 'discount amount'){
                $total_amount = $total_amount - $coupon->price;
                if($total_amount < 0){
                    $total_amount = 0;
                }
            }
            if($coupon->type_coupon == 'percentage discount'){
                $total_amount = ((100 - $coupon->discount) / 100) * $total_amount;
            }

            return [$total_amount, $coupon['uuid']];

        }catch (\Exception $e) {
            // Tangkap exception dan kirimkan pesan kesalahan
            return ['message' => $e->getMessage(), 'success' => false];
        }
    }

    public function checkAvailableCoupon($request, $user, $total_amount){
        $checkCoupon = $this->checkCoupon($request->coupon, $user);

        if($checkCoupon['success'] == false){
            return $checkCoupon;
        }
        if($checkCoupon['type_coupon'] == 'discount amount'){
            $total_amount = $total_amount - $checkCoupon['amount'];
            if($total_amount < 0){
                $total_amount = 0;
            }
        }
        if($checkCoupon['type_coupon'] == 'percentage discount'){
            $total_amount = ((100 - $checkCoupon['discount_percentage']) / 100) * $total_amount;
        }

        return [$total_amount, $checkCoupon['coupon_uuid']];
    }

    public function countDiscount($request, $user) {
        
        if (isset($request->coupon) && count($request->coupon) > 5) {
            return response()->json([
                'message' => "Maximum allowed coupons is 5",
            ], 400);
        }

        $this->paymentGateway = PaymentGatewaySetting::active();
        $sub_total = 0; // total harga paket
        $admin_fee = $this->paymentGateway ? $this->paymentGateway->admin_fee : 0; // biaya admin
        $final_amount = 0; // total harga akhir yang dibayar user yang sudah termasuk diskon dan biaya admin

        $total_amount = 0;
        $list_coupon_not_restricted = [];
        $list_coupon_package = [];
        $list_coupon_category = [];
        $list_of_package_and_category = [];
        $coupon_discounts = [];

        // cek semua kuponnya
        foreach ($request->coupon as $key => $code) {
            $get_coupon = Coupon::where([
                'code' => $code
            ])->first();

            if($get_coupon == null){
                return response()->json([
                    'coupon_code' => $code,
                    'message' => 'Coupon not found',
                ], 404);
            }

            $coupon_discounts[$get_coupon->code] = 0;

            if($get_coupon->is_restricted == 1){
                if($get_coupon->restricted_by == 'package'){
                    $list_coupon_package[] = [
                        'uuid' => $get_coupon->uuid,
                        'type_coupon' => $get_coupon->type_coupon,
                        'type_limit' => $get_coupon->type_limit,
                        'code' => $get_coupon->code,
                        'price' => $get_coupon->price,
                        'discount' => $get_coupon->discount,
                        'limit' => $get_coupon->limit,
                        'expired_date' => $get_coupon->expired_date,
                        'limit_per_user' => $get_coupon->limit_per_user,
                        'is_restricted' => $get_coupon->is_restricted,
                        'restricted_by' => $get_coupon->restricted_by,
                        'package_uuid' => $get_coupon->package_uuid,
                        'category_uuid' => $get_coupon->category_uuid,
                    ];
                }elseif($get_coupon->restricted_by == 'category'){
                    $list_coupon_category[] = [
                        'uuid' => $get_coupon->uuid,
                        'type_coupon' => $get_coupon->type_coupon,
                        'type_limit' => $get_coupon->type_limit,
                        'code' => $get_coupon->code,
                        'price' => $get_coupon->price,
                        'discount' => $get_coupon->discount,
                        'limit' => $get_coupon->limit,
                        'expired_date' => $get_coupon->expired_date,
                        'limit_per_user' => $get_coupon->limit_per_user,
                        'is_restricted' => $get_coupon->is_restricted,
                        'restricted_by' => $get_coupon->restricted_by,
                        'package_uuid' => $get_coupon->package_uuid,
                        'category_uuid' => $get_coupon->category_uuid,
                    ];
                }
            }else{
                $list_coupon_not_restricted[] = [
                    'uuid' => $get_coupon->uuid,
                    'type_coupon' => $get_coupon->type_coupon,
                    'type_limit' => $get_coupon->type_limit,
                    'code' => $get_coupon->code,
                    'price' => $get_coupon->price,
                    'discount' => $get_coupon->discount,
                    'limit' => $get_coupon->limit,
                    'expired_date' => $get_coupon->expired_date,
                    'limit_per_user' => $get_coupon->limit_per_user,
                    'is_restricted' => $get_coupon->is_restricted,
                    'restricted_by' => $get_coupon->restricted_by,
                    'package_uuid' => $get_coupon->package_uuid,
                    'category_uuid' => $get_coupon->category_uuid,
                ];
            }
        }
	$list_package = [];

        foreach ($request->packages as $index => $package) {
            // cek apakah package tersebut tersedia
            $getPackage = $this->checkAvailablePackage($package['package_uuid']);
            if($getPackage == null){
                return response()->json([
                    'message' => "Package not found",
                ], 404);
            }

            $unpublished = $this->rejectUnpublishedPackage($getPackage, $user->uuid);
            if($unpublished != null){
                return $unpublished;
            }
	   $list_package[] = $getPackage;

            // cek apakah user sudah pernah membeli lifetime package tersebut
            $checkPurchasedPackage = $this->checkPurchasedPackage($request, $package['package_uuid'], $user->uuid);
            if($checkPurchasedPackage != null){
                return $checkPurchasedPackage;
            }

            $detail_amount = 0;

            if($getPackage->learner_accesibility == 'paid'){
                if($package['type_of_purchase'] == 'lifetime'){
                    $detail_amount = $getPackage->price_lifetime;
                }elseif($package['type_of_purchase'] == 'one month'){
                    $detail_amount = $getPackage->price_one_month;
                }elseif($package['type_of_purchase'] == 'three months'){
                    $detail_amount = $getPackage->price_three_months;
                }elseif($package['type_of_purchase'] == 'six months'){
                    $detail_amount = $getPackage->price_six_months;
                }elseif($package['type_of_purchase'] == 'one year'){
                    $detail_amount = $getPackage->price_one_year;
                }

                $totalDetailAmount = $detail_amount - $getPackage->discount;
                $sub_total += $totalDetailAmount;

                if($totalDetailAmount < 0){
                    $totalDetailAmount = 0;
                }

                // algoritma untuk cek code coupon yang ada package_uuid nya (code khusus pakcage)
                if($totalDetailAmount > 0){
                    if(count($list_coupon_package) > 0){
                        foreach ($list_coupon_package as $key1 => $coupon_package) {
                            if($coupon_package['package_uuid'] == $getPackage->uuid){
                                $checkClaimedCoupon = ClaimedCoupon::where('is_used', 1)->where([
                                    'coupon_uuid' => $coupon_package['uuid'],
                                    'user_uuid' => $user->uuid,
                                ])->get();

                                if(count($checkClaimedCoupon) >= $coupon_package['limit_per_user']){
                                    return response()->json([
                                        'message' => 'You\'ve already redeemed this coupon',
                                    ], 400);
                                }

                                if($coupon_package['type_limit'] == 1){
                                    // check limit
                                    $checkClaimedCoupon = ClaimedCoupon::where('is_used', 1)->where([
                                        'coupon_uuid' => $coupon_package['uuid'],
                                    ])->count();
                                    if($checkClaimedCoupon >= $coupon_package['limit']){
                                        return response()->json([
                                            'message' => 'The coupon has run out of limit',
                                        ], 400);
                                    }
                                }
                                if($coupon_package['type_limit'] == 2){
                                    $today = new DateTime();
                                    $expiredDate = DateTime::createFromFormat('Y-m-d H:i:s', $coupon_package['expired_date']);

                                    if ($today > $expiredDate) {
                                        return response()->json([
                                            'message' => 'The coupon has expired',
                                        ], 400);
                                    }
                                }

                                $before_discount = $totalDetailAmount;
                                if($coupon_package['type_coupon'] == 'discount amount'){
                                    $totalDetailAmount = $totalDetailAmount - $coupon_package['price'];
                                    if($totalDetailAmount < 0){
                                        $totalDetailAmount = 0;
                                    }
                                }
                                if($coupon_package['type_coupon'] == 'percentage discount'){
                                    $totalDetailAmount = ((100 - $coupon_package['discount']) / 100) * $totalDetailAmount;
                                }
                                $coupon_discounts[$coupon_package['code']] += $before_discount - $totalDetailAmount;
                            }
                        }
                    }
                }

                $list_of_package_and_category[] = [
                    "package_uuid" => $getPackage->uuid,
                    "category_uuid" => $getPackage->category_uuid,
                    "total_detail_amount" => $totalDetailAmount,
                ];

                $paid_packages[] = [
                    'package_uuid' => $getPackage->uuid,
                    'transaction_type' => $getPackage->package_type,
                    'user_uuid' => $user->uuid,
                    'type_of_purchase' => $package['type_of_purchase'],
                    'detail_amount' => $totalDetailAmount,
                ];

            }elseif($getPackage->learner_accesibility == 'free'){
                $free_packages[] = [
                    'package_uuid' => $getPackage->uuid,
                    'transaction_type' => $getPackage->package_type,
                    'user_uuid' => $user->uuid,
                    'type_of_purchase' => 'lifetime',
                    'detail_amount' => 0,
                ];
            }
        }

        if(count($list_coupon_category) > 0){

            $totalDiscCategory = 0;
            $listDiscCategory = [];
            foreach ($list_coupon_category as $key1 => $coupon_category) {
                $list_of_package_by_this_category= [];
                foreach ($list_of_package_and_category as $index1 => $data) {
                    if($data['category_uuid'] == $coupon_category['category_uuid']){
                        $list_of_package_by_this_category[] = $data;
                        unset($list_of_package_and_category[$index1]);
                    }
                }


                    $total_percategory = 0;
                    foreach ($list_of_package_by_this_category as $index2 => $list) {
                        $total_percategory += $list['total_detail_amount'];
                    }
                    $checkClaimedCoupon = ClaimedCoupon::where('is_used', 1)->where([
                        'coupon_uuid' => $coupon_category['uuid'],
                        'user_uuid' => $user->uuid,
                    ])->get();

                    if(count($checkClaimedCoupon) >= $coupon_category['limit_per_user']){
                        return response()->json([
                            'coupon_code' => $coupon_category['code'],
                            'message' => 'You\'ve already redeemed this coupon',
                        ], 400);
                    }

                    if($coupon_category['type_limit'] == 1){
                        // check limit
                        $checkClaimedCoupon = ClaimedCoupon::where('is_used', 1)->where([
                            'coupon_uuid' => $coupon_category['uuid'],
                        ])->count();
                        if($checkClaimedCoupon >= $coupon_category['limit']){
                            return response()->json([
                                'coupon_code' => $coupon_category['code'],
                                'message' => 'The coupon has run out of limit',
                            ], 400);
                        }
                    }
                    if($coupon_category['type_limit'] == 2){
                        $today = new DateTime();
                        $expiredDate = DateTime::createFromFormat('Y-m-d H:i:s', $coupon_category['expired_date']);

                        if ($today > $expiredDate) {
                            return response()->json([
                                'coupon_code' => $coupon_category['code'],
                                'message' => 'The coupon has expired',
                            ], 400);
                        }
                    }

                    $before_discount = $total_percategory;
                    if($coupon_category['type_coupon'] == 'discount amount'){
                        $total_percategory = $total_percategory - $coupon_category['price'];
                        // if($total_percategory < 0){
                        //     $total_percategory = 0;
                        // }
                    }
                    if($coupon_category['type_coupon'] == 'percentage discount'){
                        $total_percategory = ((100 - $coupon_category['discount']) / 100) * $total_percategory;
                    }

                    $coupon_discounts[$coupon_category['code']] += $before_discount - $total_percategory;

                    $total_amount += $total_percategory;
                
            }
        }

        foreach ($list_of_package_and_category as $index1 => $data) {
            $total_amount += $data['total_detail_amount'];
        }

        if(count($list_coupon_not_restricted) > 0){
            foreach ($list_coupon_not_restricted as $key1 => $coupon) {
                $checkClaimedCoupon = ClaimedCoupon::where('is_used', 1)->where([
                    'coupon_uuid' => $coupon['uuid'],
                    'user_uuid' => $user->uuid,
                ])->get();

                if(count($checkClaimedCoupon) >= $coupon['limit_per_user']){
                    return response()->json([
                        'coupon_code' => $coupon['code'],
                        'message' => 'You\'ve already redeemed this coupon',
                    ], 400);
                }

                if($coupon['type_limit'] == 1){
                    // check limit
                    $checkClaimedCoupon = ClaimedCoupon::where('is_used', 1)->where([
                        'coupon_uuid' => $coupon['uuid'],
                    ])->count();
                    if($checkClaimedCoupon >= $coupon['limit']){
                        return response()->json([
                            'coupon_code' => $coupon['code'],
                            'message' => 'The coupon has run out of limit',
                        ], 400);
                    }
                }
                if($coupon['type_limit'] == 2){
                    $today = new DateTime();
                    $expiredDate = DateTime::createFromFormat('Y-m-d H:i:s', $coupon['expired_date']);

                    if ($today > $expiredDate) {
                        return response()->json([
                            'coupon_code' => $coupon['code'],
                            'message' => 'The coupon has expired',
                        ], 400);
                    }
                }

                $before_discount = $total_amount;
                if($coupon['type_coupon'] == 'discount amount'){
                    $total_amount = $total_amount - $coupon['price'];
                    if($total_amount < 0){
                        $total_amount = 0;
                    }
                }
                if($coupon['type_coupon'] == 'percentage discount'){
                    $total_amount = ((100 - $coupon['discount']) / 100) * $total_amount;
                }
                $coupon_discounts[$coupon['code']] += $before_discount - $total_amount;
            }
        }

        if($total_amount > 0) {
            $final_amount = $total_amount + $admin_fee;
        }
        $selectedCoupon = $request->selectedCoupon ? Coupon::with(['package', 'category'])->where([
                'code' => $request->selectedCoupon,
            ])->first() : null;
        if($selectedCoupon && $selectedCoupon->is_restricted == 1){
            if($selectedCoupon->restricted_by === "package") {
                $exists = collect($request->packages)->contains('package_uuid', $selectedCoupon->package_uuid);
                if (!$exists) {
                    return response()->json([
                        'coupon_code' => $selectedCoupon,
                        'message' => 'Coupon ' . $selectedCoupon['code'] . ' is only available for ' . $selectedCoupon->package->name . ' package',
                    ], 400);
                }
            } else if($selectedCoupon->restricted_by === "category") {
                $exists = collect($list_package)->contains('category_uuid', $selectedCoupon->category_uuid);
		
                if (!$exists) {
                    return response()->json([
                        'coupon_code' => $selectedCoupon,
                        'message' => 'Coupon ' . $selectedCoupon['code'] . ' is only available for ' . $selectedCoupon->category->name . ' category',
                    ], 400);
                }

            }

        }
        return response()->json([
            'message' => 'Success count discount',
            'sub_total' => $sub_total,
            'admin_fee' => $admin_fee,
            'admin_fee_applied' => $total_amount > 0 ? $admin_fee : 0,
            'total' => $final_amount,
            'total_discount' => round(array_sum($coupon_discounts)),
            'coupons' => collect($coupon_discounts)->map(function ($discount, $code) {
                return ['code' => $code, 'discount' => round($discount)];
            })->values(),
            "coupon_restrict" => $list_coupon_package,
            "coupon" => $selectedCoupon ? [
                'coupon_uuid'=>$selectedCoupon['uuid'],
                'type_coupon' => $selectedCoupon['type_coupon'],
                'discount_percentage' => $selectedCoupon['discount'],
                'amount' => $selectedCoupon['price'],
            ] : null,
        ], 200);

    }

}
