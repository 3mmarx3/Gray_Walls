<?php
declare(strict_types=1);

class GrayWallsTracking
{
    private static ?PDO $pdo = null;
    private static ?array $settingsCache = null;

    public const SECRET_KEYS = [
        'ga4_api_secret',
        'meta_capi_token',
        'tiktok_api_token',
        'pinterest_api_token',
    ];

    public static function init(PDO $pdo): void
    {
        self::$pdo = $pdo;
        self::$settingsCache = null;
    }

    public static function getAllSettings(): array
    {
        if (self::$settingsCache !== null) {
            return self::$settingsCache;
        }
        $out = [];
        if (!self::$pdo) {
            return $out;
        }
        try {
            $rows = self::$pdo->query('SELECT setting_key, setting_value FROM tracking_settings')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $out[(string)$r['setting_key']] = (string)($r['setting_value'] ?? '');
            }
        } catch (Throwable $e) {
        }
        self::$settingsCache = $out;
        return $out;
    }

    public static function getSetting(string $key, string $default = ''): string
    {
        $all = self::getAllSettings();
        return isset($all[$key]) && $all[$key] !== '' ? $all[$key] : $default;
    }

    public static function setSetting(string $key, string $value): void
    {
        if (!self::$pdo) {
            return;
        }
        $isSecret = in_array($key, self::SECRET_KEYS, true) ? 1 : 0;
        $stmt = self::$pdo->prepare('
            INSERT INTO tracking_settings (setting_key, setting_value, is_secret)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), is_secret = VALUES(is_secret), updated_at = NOW()
        ');
        $stmt->execute([$key, $value, $isSecret]);
        self::$settingsCache = null;
    }

    public static function validateId(string $platform, string $id): array
    {
        $id = trim($id);
        if ($id === '') {
            return ['valid' => false, 'reason' => 'Not configured (empty ID)'];
        }
        switch ($platform) {
            case 'gtm':
                return preg_match('/^GTM-[A-Z0-9]{4,12}$/i', $id)
                    ? ['valid' => true, 'reason' => 'Valid GTM Container ID']
                    : ['valid' => false, 'reason' => 'Expected format: GTM-XXXXXXX'];
            case 'ga4':
                return preg_match('/^G-[A-Z0-9]{6,14}$/i', $id)
                    ? ['valid' => true, 'reason' => 'Valid GA4 Measurement ID']
                    : ['valid' => false, 'reason' => 'Expected format: G-XXXXXXXXXX'];
            case 'meta':
                return preg_match('/^[0-9]{10,20}$/', $id)
                    ? ['valid' => true, 'reason' => 'Valid Meta Pixel ID']
                    : ['valid' => false, 'reason' => 'Expected 10-20 numeric digits'];
            case 'tiktok':
                return preg_match('/^[A-Z0-9]{10,30}$/i', $id)
                    ? ['valid' => true, 'reason' => 'Valid TikTok Pixel ID']
                    : ['valid' => false, 'reason' => 'Expected alphanumeric TikTok Pixel ID'];
            case 'google_ads':
                return preg_match('/^AW-[0-9]{6,14}$/i', $id)
                    ? ['valid' => true, 'reason' => 'Valid Google Ads Conversion ID']
                    : ['valid' => false, 'reason' => 'Expected format: AW-XXXXXXXXXX'];
            case 'pinterest':
                return preg_match('/^[0-9]{10,20}$/', $id)
                    ? ['valid' => true, 'reason' => 'Valid Pinterest Tag ID']
                    : ['valid' => false, 'reason' => 'Expected numeric Pinterest Tag ID'];
            default:
                return ['valid' => true, 'reason' => 'OK'];
        }
    }

    public static function isGtmContainerExpected(): bool
    {
        $enabled = self::getSetting('gtm_enabled', '0') === '1';
        $id = self::getSetting('gtm_container_id', '');
        return $enabled && self::validateId('gtm', $id)['valid'];
    }

    public static function getEnabledEvents(): array
    {
        if (!self::$pdo) {
            return [];
        }
        try {
            $rows = self::$pdo->query('SELECT event_name, destinations FROM tracking_events WHERE is_enabled = 1')->fetchAll(PDO::FETCH_ASSOC);
            $out = [];
            foreach ($rows as $r) {
                $out[(string)$r['event_name']] = array_values(array_filter(array_map('trim', explode(',', (string)$r['destinations']))));
            }
            return $out;
        } catch (Throwable $e) {
            return [];
        }
    }

    public static function isPurchaseAlreadyTracked(?int $orderId, ?string $orderNumber): bool
    {
        if (!self::$pdo || (!$orderId && !$orderNumber)) {
            return false;
        }
        try {
            $stmt = self::$pdo->prepare("
                SELECT COUNT(*) FROM tracking_events_log
                WHERE event_name = 'purchase' AND ((? > 0 AND order_id = ?) OR (? <> '' AND order_number = ?))
            ");
            $oid = (int)($orderId ?? 0);
            $onum = trim((string)($orderNumber ?? ''));
            $stmt->execute([$oid, $oid, $onum, $onum]);
            return (int)$stmt->fetchColumn() > 0;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function logError(string $integrationKey, ?string $eventName, string $errorType, string $message, array $diagnostic = [], string $severity = 'error'): void
    {
        if (!self::$pdo) {
            return;
        }
        $safeDiag = self::sanitizePayload($diagnostic);
        try {
            $stmt = self::$pdo->prepare('
                INSERT INTO tracking_logs (integration_key, event_name, error_type, severity, message, diagnostic_json)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                $integrationKey,
                $eventName,
                $errorType,
                $severity,
                $message,
                json_encode($safeDiag, JSON_UNESCAPED_UNICODE),
            ]);
        } catch (Throwable $e) {
        }
    }

    public static function recordEvent(string $eventName, array $payload = [], string $source = 'browser', string $platform = 'datalayer', ?int $orderId = null, ?string $orderNumber = null): string
    {
        $eventId = !empty($payload['event_id']) ? (string)$payload['event_id'] : ('gw_' . bin2hex(random_bytes(8)));
        if (!self::$pdo) {
            return $eventId;
        }
        $safePayload = self::sanitizePayload($payload);
        $value = isset($payload['value']) ? (float)$payload['value'] : null;
        $currency = isset($payload['currency']) ? substr((string)$payload['currency'], 0, 10) : 'EGP';
        $pageUrl = isset($payload['page_url']) ? substr((string)$payload['page_url'], 0, 500) : ((string)($_SERVER['REQUEST_URI'] ?? ''));

        try {
            $stmt = self::$pdo->prepare('
                INSERT INTO tracking_events_log (event_id, event_name, source, platform, page_url, order_id, order_number, event_value, currency, payload_json, delivery_status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "recorded")
            ');
            $stmt->execute([
                $eventId,
                $eventName,
                $source,
                $platform,
                $pageUrl,
                $orderId,
                $orderNumber,
                $value,
                $currency,
                json_encode($safePayload, JSON_UNESCAPED_UNICODE),
            ]);

            $upd = self::$pdo->prepare('UPDATE tracking_events SET trigger_count = trigger_count + 1, last_triggered_at = NOW(), diagnostic_status = "dispatched" WHERE event_name = ?');
            $upd->execute([$eventName]);
        } catch (Throwable $e) {
        }
        return $eventId;
    }

    public static function dispatchServerEvents(string $eventName, array $params, string $eventId): array
    {
        $results = [];
        $cfg = self::getAllSettings();
        if (($cfg['server_side_enabled'] ?? '0') !== '1') {
            return $results;
        }

        $metaId = trim((string)($cfg['meta_pixel_id'] ?? ''));
        $metaToken = trim((string)($cfg['meta_capi_token'] ?? ''));
        $metaMap = ['view_item' => 'ViewContent', 'search' => 'Search', 'add_to_cart' => 'AddToCart', 'begin_checkout' => 'InitiateCheckout', 'add_payment_info' => 'AddPaymentInfo', 'purchase' => 'Purchase', 'generate_lead' => 'Lead', 'form_submit' => 'Lead', 'sign_up' => 'CompleteRegistration', 'click_whatsapp' => 'Contact', 'contact' => 'Contact', 'customize_product' => 'CustomizeProduct'];
        if (($cfg['meta_capi_enabled'] ?? '0') === '1' && self::validateId('meta', $metaId)['valid'] && $metaToken !== '' && isset($metaMap[$eventName])) {
            $customData = [
                'currency' => (string)($params['currency'] ?? 'EGP'),
                'value' => round((float)($params['value'] ?? 0), 2),
                'content_type' => 'product',
            ];
            if (!empty($params['content_ids']) && is_array($params['content_ids'])) {
                $customData['content_ids'] = array_values(array_map('strval', $params['content_ids']));
            } elseif (!empty($params['item_id'])) {
                $customData['content_ids'] = [(string)$params['item_id']];
            }
            if (!empty($params['item_name'])) {
                $customData['content_name'] = (string)$params['item_name'];
            }
            if (!empty($params['num_items'])) {
                $customData['num_items'] = (int)$params['num_items'];
            }
            if (!empty($params['transaction_id'])) {
                $customData['order_id'] = (string)$params['transaction_id'];
            }
            if (!empty($params['search_term'])) {
                $customData['search_string'] = (string)$params['search_term'];
            }
            if (!empty($params['items']) && is_array($params['items'])) {
                $cItems = [];
                foreach ($params['items'] as $it) {
                    if (is_array($it)) {
                        $cItems[] = [
                            'id' => (string)($it['id'] ?? ($it['item_id'] ?? '')),
                            'quantity' => max(1, (int)($it['quantity'] ?? 1)),
                            'item_price' => round((float)($it['item_price'] ?? ($it['price'] ?? 0)), 2),
                        ];
                    }
                }
                if (!empty($cItems)) {
                    $customData['contents'] = $cItems;
                }
            }
            $eventNode = [
                'event_name' => $metaMap[$eventName],
                'event_time' => time(),
                'event_id' => $eventId,
                'action_source' => 'website',
                'custom_data' => $customData,
            ];
            if (!empty($params['page_url'])) {
                $eventNode['event_source_url'] = (string)$params['page_url'];
            }
            $body = ['data' => [$eventNode]];
            if (!empty($cfg['meta_test_event_code'])) {
                $body['test_event_code'] = (string)$cfg['meta_test_event_code'];
            }
            $results['meta_capi'] = self::postJson('meta', $eventName, "https://graph.facebook.com/v19.0/{$metaId}/events?access_token=" . rawurlencode($metaToken), $body);
        }

        $ttId = trim((string)($cfg['tiktok_pixel_id'] ?? ''));
        $ttToken = trim((string)($cfg['tiktok_api_token'] ?? ''));
        $ttMap = ['view_item' => 'ViewContent', 'search' => 'Search', 'add_to_cart' => 'AddToCart', 'begin_checkout' => 'InitiateCheckout', 'add_payment_info' => 'AddPaymentInfo', 'purchase' => 'CompletePayment', 'generate_lead' => 'SubmitForm', 'click_whatsapp' => 'Contact', 'sign_up' => 'CompleteRegistration'];
        if (($cfg['tiktok_events_api_enabled'] ?? '0') === '1' && self::validateId('tiktok', $ttId)['valid'] && $ttToken !== '' && isset($ttMap[$eventName])) {
            $body = [
                'pixel_code' => $ttId,
                'event' => $ttMap[$eventName],
                'event_id' => $eventId,
                'timestamp' => gmdate('c'),
                'properties' => [
                    'currency' => (string)($params['currency'] ?? 'EGP'),
                    'value' => (float)($params['value'] ?? 0),
                ],
            ];
            if (!empty($cfg['tiktok_test_event_code'])) {
                $body['test_event_code'] = (string)$cfg['tiktok_test_event_code'];
            }
            $results['tiktok_api'] = self::postJson('tiktok', $eventName, 'https://business-api.tiktok.com/open_api/v1.3/pixel/track/', $body, ['Access-Token: ' . $ttToken]);
        }

        return $results;
    }

    private static function postJson(string $integration, string $eventName, string $url, array $payload, array $extraHeaders = []): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'cURL extension unavailable'];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $extraHeaders),
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_SLASHES),
            CURLOPT_TIMEOUT => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
        ]);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err !== '' || $code >= 400) {
            self::logError($integration, $eventName, 'server_api_failure', $err ?: ('HTTP ' . $code), ['http_status' => $code], 'error');
            return ['ok' => false, 'http_status' => $code];
        }
        return ['ok' => true, 'http_status' => $code];
    }

    public static function sanitizePayload(array $data): array
    {
        $blockedKeys = ['password', 'token', 'secret', 'api_key', 'card', 'cvv', 'credit_card', 'authorization', 'meta_capi_token', 'tiktok_api_token', 'ga4_api_secret', 'cookie'];
        $clean = [];
        foreach ($data as $k => $v) {
            $lk = strtolower((string)$k);
            $isSensitive = false;
            foreach ($blockedKeys as $bk) {
                if (strpos($lk, $bk) !== false) {
                    $isSensitive = true;
                    break;
                }
            }
            if ($isSensitive) {
                $clean[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $clean[$k] = self::sanitizePayload($v);
            } else {
                $clean[$k] = $v;
            }
        }
        return $clean;
    }

    public static function renderHeadScripts(string $basePath = '/'): string
    {
        if (defined('GW_TRACKING_HEAD_RENDERED')) {
            return '';
        }
        define('GW_TRACKING_HEAD_RENDERED', true);

        $cfg = self::getAllSettings();
        $out = [];

        if (($cfg['gsc_enabled'] ?? '0') === '1' && !empty($cfg['gsc_verification_code'])) {
            $out[] = '<meta name="google-site-verification" content="' . htmlspecialchars($cfg['gsc_verification_code'], ENT_QUOTES, 'UTF-8') . '">';
        }

        $out[] = "<script>window.dataLayer=window.dataLayer||[];</script>";

        $gtmId = trim((string)($cfg['gtm_container_id'] ?? ''));
        $gtmOn = ($cfg['gtm_enabled'] ?? '0') === '1' && self::validateId('gtm', $gtmId)['valid'];
        if ($gtmOn) {
            $safeGtm = json_encode($gtmId);
            $out[] = "<script>(function(w,d,s,l,i){if(w.__gwGtmLoaded)return;w.__gwGtmLoaded=true;w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',{$safeGtm});</script>";
        }

        $ga4Id = trim((string)($cfg['ga4_measurement_id'] ?? ''));
        $ga4On = ($cfg['ga4_enabled'] ?? '0') === '1' && self::validateId('ga4', $ga4Id)['valid'];
        $gadsId = trim((string)($cfg['google_ads_conversion_id'] ?? ''));
        $gadsOn = ($cfg['google_ads_enabled'] ?? '0') === '1' && self::validateId('google_ads', $gadsId)['valid'];

        if ($ga4On || $gadsOn) {
            $primaryId = $ga4On ? $ga4Id : $gadsId;
            $out[] = '<script async src="https://www.googletagmanager.com/gtag/js?id=' . htmlspecialchars($primaryId, ENT_QUOTES, 'UTF-8') . '"></script>';
            $gtagJs = "window.gtag=window.gtag||function(){dataLayer.push(arguments);};gtag('js',new Date());";
            if ($ga4On) $gtagJs .= "gtag('config'," . json_encode($ga4Id) . ",{send_page_view:false});";
            if ($gadsOn) $gtagJs .= "gtag('config'," . json_encode($gadsId) . ");";
            $out[] = "<script>if(!window.__gwGtagLoaded){window.__gwGtagLoaded=true;{$gtagJs}}</script>";
        }

        $metaId = trim((string)($cfg['meta_pixel_id'] ?? ''));
        $metaOn = ($cfg['meta_pixel_enabled'] ?? '0') === '1' && self::validateId('meta', $metaId)['valid'];
        if ($metaOn) {
            $safeMeta = json_encode($metaId);
            $out[] = "<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init',{$safeMeta});</script>";
        }

        $ttId = trim((string)($cfg['tiktok_pixel_id'] ?? ''));
        $ttOn = ($cfg['tiktok_pixel_enabled'] ?? '0') === '1' && self::validateId('tiktok', $ttId)['valid'];
        if ($ttOn) {
            $safeTt = json_encode($ttId);
            $out[] = "<script>!function(w,d,t){if(w.ttq)return;w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=['page','track','identify','instances','debug','on','off','once','ready','alias','group','enableCookie','disableCookie'];ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.load=function(e){var i='https://analytics.tiktok.com/i18n/pixel/events.js';var o=d.createElement('script');o.type='text/javascript';o.async=!0;o.src=i+'?sdkid='+e+'&lib='+t;var a=d.getElementsByTagName('script')[0];a.parentNode.insertBefore(o,a)};ttq.load({$safeTt});}(window,document,'ttq');</script>";
        }

        $pinId = trim((string)($cfg['pinterest_tag_id'] ?? ''));
        $pinOn = ($cfg['pinterest_enabled'] ?? '0') === '1' && self::validateId('pinterest', $pinId)['valid'];
        if ($pinOn) {
            $safePin = json_encode($pinId);
            $out[] = "<script>!function(e){if(!window.pintrk){window.pintrk=function(){window.pintrk.queue.push(Array.prototype.slice.call(arguments))};var n=window.pintrk;n.queue=[],n.version='3.0';var t=document.createElement('script');t.async=!0,t.src=e;var r=document.getElementsByTagName('script')[0];r.parentNode.insertBefore(t,r)}}('https://s.pinimg.com/ct/core.js');pintrk('load',{$safePin});</script>";
        }

        if (($cfg['custom_scripts_enabled'] ?? '0') === '1' && !empty($cfg['custom_head_script'])) {
            $cs = (string)$cfg['custom_head_script'];
            if (stripos($cs, '<?php') === false && stripos($cs, 'document.cookie') === false) {
                $out[] = $cs;
            }
        }

        $enabledEvents = self::getEnabledEvents();
        $publicConfig = [
            'endpoint' => rtrim($basePath, '/') . '/api/track_event.php',
            'gtm' => $gtmOn,
            'ga4' => $ga4On,
            'meta' => $metaOn,
            'tiktok' => $ttOn,
            'google_ads' => $gadsOn,
            'google_ads_id' => $gadsOn ? $gadsId : '',
            'google_ads_label' => $gadsOn ? trim((string)($cfg['google_ads_conversion_label'] ?? '')) : '',
            'google_ads_lead_label' => $gadsOn ? trim((string)($cfg['google_ads_lead_label'] ?? '')) : '',
            'pinterest' => $pinOn,
            'events' => $enabledEvents,
        ];
        $cfgJson = json_encode($publicConfig, JSON_UNESCAPED_SLASHES);

        $out[] = "<script>
(function(){
  if(window.__gwTrackerReady) return;
  window.__gwTrackerReady = true;
  var cfg = {$cfgJson};
  var metaMap = {page_view:'PageView',view_item:'ViewContent',search:'Search',add_to_cart:'AddToCart',begin_checkout:'InitiateCheckout',add_payment_info:'AddPaymentInfo',purchase:'Purchase',generate_lead:'Lead',form_submit:'Lead',sign_up:'CompleteRegistration',click_whatsapp:'Contact',contact:'Contact',customize_product:'CustomizeProduct'};
  var ttMap = {page_view:'PageView',view_item:'ViewContent',search:'Search',add_to_cart:'AddToCart',begin_checkout:'InitiateCheckout',add_payment_info:'AddPaymentInfo',purchase:'CompletePayment',generate_lead:'SubmitForm',form_submit:'SubmitForm',click_whatsapp:'Contact',contact:'Contact',sign_up:'CompleteRegistration',customize_product:'SubmitForm'};
  var pinMap = {page_view:'pagevisit',view_item_list:'viewcategory',search:'search',view_item:'pagevisit',add_to_cart:'addtocart',begin_checkout:'checkout',purchase:'checkout',generate_lead:'lead',sign_up:'signup',customize_product:'lead'};
  function mkId(){ return 'gw_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2,10); }
  window.gwTrack = function(eventName, params){
    if(!eventName || !cfg.events || !cfg.events[eventName]) return false;
    if(eventName === 'page_view'){
      if(window.__gwPageViewFired) return false;
      window.__gwPageViewFired = true;
    }
    params = Object.assign({currency:'EGP'}, params || {});
    if(eventName === 'purchase' && params.transaction_id){
      var dedupKey = 'gw_purchase_sent_' + params.transaction_id;
      try {
        if(localStorage.getItem(dedupKey)) return false;
        localStorage.setItem(dedupKey, String(Date.now()));
      } catch(e){}
    }
    var eventId = params.event_id || mkId();
    params.event_id = eventId;
    var dests = cfg.events[eventName] || [];
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push(Object.assign({event:eventName, event_id:eventId}, params));
    if(cfg.ga4 && typeof window.gtag === 'function' && dests.indexOf('ga4') !== -1){
      window.gtag('event', eventName, params);
    }
    if(cfg.meta && typeof window.fbq === 'function' && dests.indexOf('meta') !== -1 && metaMap[eventName]){
      if(eventName === 'page_view'){
        window.fbq('track', 'PageView', {}, {eventID: eventId});
      } else {
        var mParams = {currency: params.currency || 'EGP'};
        if(typeof params.value !== 'undefined' && params.value !== null){
          mParams.value = Number(params.value) || 0;
        }
        var isEcom = (eventName === 'view_item' || eventName === 'add_to_cart' || eventName === 'begin_checkout' || eventName === 'add_payment_info' || eventName === 'purchase');
        if(isEcom){
          mParams.content_type = 'product';
        }
        if(Array.isArray(params.content_ids) && params.content_ids.length){
          mParams.content_ids = params.content_ids.map(String);
        } else if(params.item_id){
          mParams.content_ids = [String(params.item_id)];
        }
        if(params.item_name) mParams.content_name = String(params.item_name);
        if(params.search_term) mParams.search_string = String(params.search_term);
        if(params.num_items){
          mParams.num_items = Number(params.num_items) || 1;
        } else if(params.quantity){
          mParams.num_items = Number(params.quantity) || 1;
        }
        if(Array.isArray(params.items) && params.items.length){
          var cIds = [];
          var cList = [];
          var qtySum = 0;
          params.items.forEach(function(it){
            if(!it) return;
            var cid = String(it.id || it.item_id || '');
            var q = Number(it.quantity || 1) || 1;
            var ip = Number(it.item_price !== undefined ? it.item_price : (it.price || 0)) || 0;
            if(cid) cIds.push(cid);
            qtySum += q;
            cList.push({id: cid, quantity: q, item_price: ip});
          });
          if(cList.length) mParams.contents = cList;
          if(!mParams.content_ids && cIds.length) mParams.content_ids = cIds;
          if(!mParams.num_items && qtySum > 0) mParams.num_items = qtySum;
        }
        window.fbq('track', metaMap[eventName], mParams, {eventID: eventId});
      }
    }
    if(cfg.tiktok && typeof window.ttq === 'object' && dests.indexOf('tiktok') !== -1 && ttMap[eventName]){
      if(eventName === 'page_view'){ window.ttq.page(); }
      else {
        var tParams = {value: Number(params.value || 0), currency: params.currency || 'EGP', event_id: eventId};
        if(params.item_id) tParams.content_id = String(params.item_id);
        if(params.item_name) tParams.content_name = String(params.item_name);
        if(params.search_term) tParams.query = String(params.search_term);
        window.ttq.track(ttMap[eventName], tParams);
        if(eventName === 'purchase'){ window.ttq.track('PlaceAnOrder', tParams); }
      }
    }
    if(cfg.google_ads && typeof window.gtag === 'function' && dests.indexOf('google_ads') !== -1){
      if(eventName === 'purchase' && cfg.google_ads_id && cfg.google_ads_label){
        window.gtag('event','conversion',{send_to: cfg.google_ads_id + '/' + cfg.google_ads_label, value: Number(params.value || 0), currency: params.currency || 'EGP', transaction_id: params.transaction_id || ''});
      } else if((eventName === 'generate_lead' || eventName === 'click_whatsapp' || eventName === 'customize_product') && cfg.google_ads_id && cfg.google_ads_lead_label){
        window.gtag('event','conversion',{send_to: cfg.google_ads_id + '/' + cfg.google_ads_lead_label});
      }
    }
    if(cfg.pinterest && typeof window.pintrk === 'function' && dests.indexOf('pinterest') !== -1 && pinMap[eventName]){
      if(eventName === 'page_view'){ window.pintrk('page'); }
      else { window.pintrk('track', pinMap[eventName], {value: Number(params.value || 0), currency: params.currency || 'EGP', event_id: eventId, search_query: params.search_term || ''}); }
    }
    if(cfg.endpoint && eventName !== 'page_view'){
      try {
        var body = JSON.stringify({event_name:eventName, event_id:eventId, page_url:location.pathname+location.search, params:params});
        if(navigator.sendBeacon){ navigator.sendBeacon(cfg.endpoint, new Blob([body], {type:'application/json'})); }
        else { fetch(cfg.endpoint, {method:'POST', headers:{'Content-Type':'application/json'}, body:body, keepalive:true}).catch(function(){}); }
      } catch(e){}
    }
    return true;
  };
  document.addEventListener('DOMContentLoaded', function(){
    window.gwTrack('page_view', {page_path: location.pathname});
    document.addEventListener('click', function(ev){
      var a = ev.target && ev.target.closest ? ev.target.closest('a[href*=\"wa.me\"],a[href*=\"whatsapp\"]') : null;
      if(a){ window.gwTrack('click_whatsapp', {link_url: a.href}); }
    });
  });
})();
</script>";

        return implode("\n", $out) . "\n";
    }

    public static function renderBodyNoScript(): string
    {
        if (defined('GW_TRACKING_BODY_RENDERED')) {
            return '';
        }
        define('GW_TRACKING_BODY_RENDERED', true);
        $cfg = self::getAllSettings();
        $out = [];
        $gtmId = trim((string)($cfg['gtm_container_id'] ?? ''));
        if (($cfg['gtm_enabled'] ?? '0') === '1' && self::validateId('gtm', $gtmId)['valid']) {
            $out[] = '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . htmlspecialchars($gtmId, ENT_QUOTES, 'UTF-8') . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
        }
        $metaId = trim((string)($cfg['meta_pixel_id'] ?? ''));
        if (($cfg['meta_pixel_enabled'] ?? '0') === '1' && self::validateId('meta', $metaId)['valid']) {
            $out[] = '<noscript><img height="1" width="1" style="display:none" src="https://www.facebook.com/tr?id=' . htmlspecialchars($metaId, ENT_QUOTES, 'UTF-8') . '&amp;ev=PageView&amp;noscript=1" alt=""/></noscript>';
        }
        return empty($out) ? '' : (implode("\n", $out) . "\n");
    }
}

if (!class_exists('GarbaliaTracking', false)) {
    class_alias(GrayWallsTracking::class, 'GarbaliaTracking');
}