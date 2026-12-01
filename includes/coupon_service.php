<?php
declare(strict_types=1);

function gwClearAppliedCoupon(): void
{
    $_SESSION['gw_promo_code'] = '';
    $_SESSION['gw_promo_rate'] = 0.0;
    $_SESSION['gw_coupon_id'] = 0;
    $_SESSION['gw_coupon_type'] = '';
    $_SESSION['gw_coupon_amount'] = 0.0;
}

function gwStoreAppliedCoupon(array $coupon): void
{
    $_SESSION['gw_coupon_id'] = (int)($coupon['id'] ?? 0);
    $_SESSION['gw_promo_code'] = strtoupper(trim((string)($coupon['code'] ?? '')));
    $_SESSION['gw_coupon_type'] = (string)($coupon['discount_type'] ?? 'percentage');
    $_SESSION['gw_coupon_amount'] = (float)($coupon['discount_amount'] ?? 0.0);
    $_SESSION['gw_promo_rate'] = ($_SESSION['gw_coupon_type'] === 'percentage')
        ? (max(0.0, min(100.0, (float)$_SESSION['gw_coupon_amount'])) / 100.0)
        : 0.0;
}

function gwCalculateCouponDiscount(array $coupon, float $subtotal): float
{
    if ($subtotal <= 0.0) {
        return 0.0;
    }
    $type = strtolower((string)($coupon['discount_type'] ?? 'percentage'));
    $amount = max(0.0, (float)($coupon['discount_amount'] ?? 0.0));
    if ($type === 'fixed') {
        return round(min($subtotal, $amount), 2);
    }
    $pct = min(100.0, $amount);
    return round(min($subtotal, ($subtotal * $pct) / 100.0), 2);
}

function gwValidateCoupon(PDO $pdo, string $rawCode, float $subtotal, array $items = []): array
{
    $code = strtoupper(trim($rawCode));
    if ($code === '') {
        return [
            'ok'         => false,
            'status'     => 'empty',
            'message_en' => 'Please enter a coupon code.',
            'message_ar' => 'يرجى إدخال كود الخصم.',
            'discount'   => 0.0,
            'coupon'     => null,
        ];
    }

    if ($subtotal <= 0.0) {
        return [
            'ok'         => false,
            'status'     => 'empty_cart',
            'message_en' => 'Add an eligible item to your cart before applying a coupon.',
            'message_ar' => 'أضف منتجاً مؤهلاً إلى السلة قبل تطبيق كود الخصم.',
            'discount'   => 0.0,
            'coupon'     => null,
        ];
    }

    $stmt = $pdo->prepare('SELECT * FROM coupons WHERE UPPER(code) = ? LIMIT 1');
    $stmt->execute([$code]);
    $coupon = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$coupon) {
        return [
            'ok'         => false,
            'status'     => 'invalid',
            'message_en' => 'Invalid coupon code.',
            'message_ar' => 'كود الخصم غير صالح.',
            'discount'   => 0.0,
            'coupon'     => null,
        ];
    }

    if ((int)($coupon['is_active'] ?? 0) !== 1) {
        return [
            'ok'         => false,
            'status'     => 'disabled',
            'message_en' => 'This coupon is currently disabled.',
            'message_ar' => 'كود الخصم غير مفعل حالياً.',
            'discount'   => 0.0,
            'coupon'     => null,
        ];
    }

    $expiry = trim((string)($coupon['expiry_date'] ?? ''));
    if ($expiry !== '' && $expiry < date('Y-m-d')) {
        return [
            'ok'         => false,
            'status'     => 'expired',
            'message_en' => 'This coupon has expired.',
            'message_ar' => 'انتهت صلاحية كود الخصم.',
            'discount'   => 0.0,
            'coupon'     => null,
        ];
    }

    $usageLimit = (int)($coupon['usage_limit'] ?? 0);
    $usedCount = (int)($coupon['used_count'] ?? 0);
    if ($usageLimit > 0 && $usedCount >= $usageLimit) {
        return [
            'ok'         => false,
            'status'     => 'limit_reached',
            'message_en' => 'This coupon has reached its usage limit.',
            'message_ar' => 'تم استنفاد الحد الأقصى لاستخدام هذا الكود.',
            'discount'   => 0.0,
            'coupon'     => null,
        ];
    }

    $minOrder = (float)($coupon['min_order_amount'] ?? 0.0);
    if ($minOrder > 0.0 && $subtotal < $minOrder) {
        $fmtMin = number_format($minOrder, 0);
        return [
            'ok'         => false,
            'status'     => 'min_order',
            'min_order'  => $minOrder,
            'message_en' => 'Minimum order of ' . $fmtMin . ' EGP is required for this coupon.',
            'message_ar' => 'الحد الأدنى للطلب لاستخدام هذا الكود هو ' . $fmtMin . ' جنيه.',
            'discount'   => 0.0,
            'coupon'     => null,
        ];
    }

    $discount = gwCalculateCouponDiscount($coupon, $subtotal);
    $type = strtolower((string)($coupon['discount_type'] ?? 'percentage'));
    $amt = (float)($coupon['discount_amount'] ?? 0.0);
    $labelEn = $type === 'fixed'
        ? (number_format($amt, 0) . ' EGP off')
        : (rtrim(rtrim(number_format($amt, 2, '.', ''), '0'), '.') . '% off');
    $labelAr = $type === 'fixed'
        ? ('خصم ' . number_format($amt, 0) . ' جنيه')
        : ('خصم ' . rtrim(rtrim(number_format($amt, 2, '.', ''), '0'), '.') . '٪');

    return [
        'ok'         => true,
        'status'     => 'valid',
        'message_en' => 'Coupon ' . $coupon['code'] . ' applied (' . $labelEn . ').',
        'message_ar' => 'تم تطبيق الكود ' . $coupon['code'] . ' (' . $labelAr . ').',
        'label_en'   => $labelEn,
        'label_ar'   => $labelAr,
        'discount'   => $discount,
        'coupon'     => [
            'id'               => (int)$coupon['id'],
            'code'             => (string)$coupon['code'],
            'discount_type'    => $type,
            'discount_amount'  => $amt,
            'min_order_amount' => $minOrder,
            'expiry_date'      => $expiry !== '' ? $expiry : null,
            'usage_limit'      => $usageLimit,
            'used_count'       => $usedCount,
        ],
    ];
}

function gwGetAppliedCouponFromSession(PDO $pdo, float $subtotal, array $items = []): array
{
    $code = strtoupper(trim((string)($_SESSION['gw_promo_code'] ?? '')));
    if ($code === '') {
        return [
            'applied'  => false,
            'code'     => '',
            'discount' => 0.0,
            'coupon'   => null,
            'status'   => 'none',
            'label_en' => '',
            'label_ar' => '',
        ];
    }

    $res = gwValidateCoupon($pdo, $code, $subtotal, $items);
    if (!$res['ok']) {
        if ($subtotal > 0.0) {
            gwClearAppliedCoupon();
        }
        return [
            'applied'  => false,
            'code'     => '',
            'discount' => 0.0,
            'coupon'   => null,
            'status'   => (string)$res['status'],
            'label_en' => '',
            'label_ar' => '',
        ];
    }

    gwStoreAppliedCoupon($res['coupon']);
    return [
        'applied'  => true,
        'code'     => (string)$res['coupon']['code'],
        'discount' => (float)$res['discount'],
        'coupon'   => $res['coupon'],
        'status'   => 'valid',
        'label_en' => (string)$res['label_en'],
        'label_ar' => (string)$res['label_ar'],
    ];
}

function gwConsumeCouponUsage(PDO $pdo, int $couponId): bool
{
    if ($couponId <= 0) {
        return false;
    }
    $today = date('Y-m-d');
    $stmt = $pdo->prepare('
        UPDATE coupons
        SET used_count = used_count + 1
        WHERE id = ?
          AND is_active = 1
          AND (expiry_date IS NULL OR expiry_date >= ?)
          AND (usage_limit <= 0 OR used_count < usage_limit)
    ');
    $stmt->execute([$couponId, $today]);
    return $stmt->rowCount() === 1;
}
