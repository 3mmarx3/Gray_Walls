<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

if (!function_exists('gwComputeAnnouncementState')) {
    function gwComputeAnnouncementState(array $row, ?DateTimeImmutable $now = null): string
    {
        if ((int)($row['is_enabled'] ?? 0) !== 1) {
            return 'disabled';
        }
        if (($row['status'] ?? 'active') !== 'active') {
            return 'draft';
        }
        $tzName = trim((string)($row['timezone'] ?? 'Africa/Cairo'));
        try {
            $tz = new DateTimeZone($tzName !== '' ? $tzName : 'Africa/Cairo');
        } catch (Throwable $e) {
            $tz = new DateTimeZone('Africa/Cairo');
        }
        $current = $now ? $now->setTimezone($tz) : new DateTimeImmutable('now', $tz);

        $startStr = trim((string)($row['start_at'] ?? ''));
        $endStr = trim((string)($row['end_at'] ?? ''));

        if ($startStr !== '') {
            try {
                $startDt = new DateTimeImmutable($startStr, $tz);
                if ($current < $startDt) {
                    return 'scheduled';
                }
            } catch (Throwable $e) {
            }
        }

        if ($endStr !== '') {
            try {
                $endDt = new DateTimeImmutable($endStr, $tz);
                if ($current > $endDt) {
                    return 'expired';
                }
            } catch (Throwable $e) {
            }
        }

        return 'active';
    }
}

if (!function_exists('gwGetActiveAnnouncement')) {
    function gwGetActiveAnnouncement(PDO $pdo, ?DateTimeImmutable $now = null): ?array
    {
        try {
            $rows = $pdo->query("
                SELECT * FROM announcements
                WHERE is_enabled = 1 AND status = 'active'
                ORDER BY priority DESC, id DESC
            ")->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as $row) {
                if (gwComputeAnnouncementState($row, $now) === 'active') {
                    return $row;
                }
            }
        } catch (Throwable $e) {
        }
        return null;
    }
}

if (!function_exists('gwRenderAnnouncementBar')) {
    function gwRenderAnnouncementBar(PDO $pdo, ?DateTimeImmutable $now = null): void
    {
        $ann = gwGetActiveAnnouncement($pdo, $now);
        if (!$ann) {
            return;
        }
        $bg = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)($ann['bg_color'] ?? '')) ? (string)$ann['bg_color'] : '#765338';
        $fg = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)($ann['text_color'] ?? '')) ? (string)$ann['text_color'] : '#F4F0E9';
        $textEn = trim((string)($ann['text_en'] ?? ''));
        $textAr = trim((string)($ann['text_ar'] ?? '')) ?: $textEn;
        if ($textEn === '') {
            return;
        }
        $ctaEn = trim((string)($ann['cta_label_en'] ?? ''));
        $ctaAr = trim((string)($ann['cta_label_ar'] ?? '')) ?: $ctaEn;
        $ctaUrl = trim((string)($ann['cta_url'] ?? ''));
        $promoCode = trim((string)($ann['promo_code'] ?? ''));
        ?>
<div id="gwAnnouncementBar" class="text-center text-[11px] tracking-[.18em] uppercase py-2 px-4 leading-snug" style="background:<?= e($bg) ?>;color:<?= e($fg) ?>">
  <div class="max-w-[1400px] mx-auto flex flex-wrap items-center justify-center gap-x-3 gap-y-1">
    <span data-ar="<?= e($textAr) ?>"><?= e($textEn) ?></span>
    <?php if ($promoCode !== ''): ?>
      <span class="inline-block px-2 py-0.5 border border-current/40 text-[10px] font-bold tracking-[.14em]" dir="ltr"><?= e($promoCode) ?></span>
    <?php endif; ?>
    <?php if ($ctaEn !== '' && $ctaUrl !== ''): ?>
      <a href="<?= e(gwUrl($ctaUrl)) ?>" class="underline underline-offset-4 font-semibold hover:opacity-80 transition-opacity" data-ar="<?= e($ctaAr) ?>"><?= e($ctaEn) ?> →</a>
    <?php endif; ?>
  </div>
</div>
        <?php
    }
}
