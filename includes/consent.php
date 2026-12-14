<?php
/**
 * Cookie consent + Google Analytics, with optional advertising tracking.
 *
 * Tracking level:
 * - "analytics" (default): Google Analytics only. One Accept / Reject choice. Ad signals always denied.
 * - "ads": Analytics + Advertising. Categories Essential / Analytics / Marketing with a preferences panel,
 *   Google Consent Mode v2 ad signals (ad_storage, ad_user_data, ad_personalization), optional Google Ads,
 *   Meta Pixel and LinkedIn Insight tags (loaded only with Marketing consent).
 *
 * Opt-in only: nothing loads from Google, Meta or LinkedIn until the visitor accepts.
 *
 * - Choice stored in a first-party `xlse_consent` cookie (strictly necessary): "a1m0" = analytics yes, marketing no.
 *   Optional cookie domain (e.g. .example.com) shares the choice with subdomains such as an app.
 * - Links to #cookie-settings (or [xlse_cookie_settings]) reopen the choice. JS: window.xlseOpenPreferences().
 * - window.xlseConsent = {analytics, marketing}; `xlse:consent` event on document with the same detail.
 * - Withdrawing consent disables the tags and deletes their first-party cookies.
 * - Global Privacy Control = reject (no banner, nothing loads). Logged-in users are never tracked.
 * - Styling via CSS variables (--xlse-bg, --xlse-text, --xlse-border, --xlse-accent, --xlse-accent-text,
 *   --xlse-link, --xlse-font, --xlse-radius).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function xlse_consent_defaults() {
	return [
		'enabled'      => 0,
		'level'        => 'analytics',   // analytics | ads
		'ga_id'        => '',
		'aw_id'        => '',
		'fb_id'        => '',
		'li_id'        => '',
		'message'      => '',            // empty = default text for the level
		'accept_label' => __( 'Accept', 'xllentech-lightweight-site-essentials' ),
		'reject_label' => __( 'Reject', 'xllentech-lightweight-site-essentials' ),
		'policy_label' => __( 'Cookie Policy', 'xllentech-lightweight-site-essentials' ),
		'policy_url'   => '',
		'cookie_domain' => '',
		'days'         => 180,
		'position'     => 'left',
	];
}

/** Default banner texts per level. */
function xlse_consent_texts( $level ) {
	if ( 'ads' === $level ) {
		return [
			'message' => __( 'We use cookies to understand how our website is used and to measure our advertising. Essential cookies are always on.', 'xllentech-lightweight-site-essentials' ),
		];
	}
	return [
		'message' => __( 'We use cookies to understand how our website is used and to improve it. Essential cookies are always on.', 'xllentech-lightweight-site-essentials' ),
	];
}

function xlse_consent_settings() {
	$s = wp_parse_args( (array) get_option( 'xlse_consent', [] ), xlse_consent_defaults() );
	if ( '' === $s['policy_url'] ) {
		$pid             = (int) get_option( 'wp_page_for_privacy_policy' );
		$s['policy_url'] = $pid ? (string) get_permalink( $pid ) : '';
	}
	return $s;
}

function xlse_consent_active() {
	$s = xlse_consent_settings();
	if ( empty( $s['enabled'] ) ) {
		return false;
	}
	return '' !== $s['ga_id'] || ( 'ads' === $s['level'] && ( '' !== $s['aw_id'] || '' !== $s['fb_id'] || '' !== $s['li_id'] ) );
}

add_action( 'admin_init', function () {
	register_setting( 'xlse_consent_group', 'xlse_consent', [ 'type' => 'array', 'sanitize_callback' => 'xlse_consent_sanitize', 'default' => [] ] );
} );

function xlse_consent_sanitize( $in ) {
	return xlse_sanitize_once( 'xlse_consent', $in, 'xlse_consent_sanitize_inner' );
}

function xlse_consent_sanitize_inner( $in ) {
	$in  = is_array( $in ) ? $in : [];
	$d   = xlse_consent_defaults();
	$old = (array) get_option( 'xlse_consent', [] );
	$out = [
		'enabled'  => empty( $in['enabled'] ) ? 0 : 1,
		'level'    => 'ads' === ( $in['level'] ?? '' ) ? 'ads' : 'analytics',
	];
	$ids = [
		'ga_id' => [ '/^(G|GT)-[A-Z0-9]{4,20}$/', 'G-XXXXXXXXXX or GT-XXXXXXX', true ],
		'aw_id' => [ '/^AW-[0-9]{6,15}$/', 'AW-123456789', true ],
		'fb_id' => [ '/^[0-9]{6,20}$/', 'digits only', false ],
		'li_id' => [ '/^[0-9]{3,12}$/', 'digits only', false ],
	];
	$names = [ 'ga_id' => 'Google tag ID', 'aw_id' => 'Google Ads ID', 'fb_id' => 'Meta Pixel ID', 'li_id' => 'LinkedIn Partner ID' ];
	foreach ( $ids as $k => $rule ) {
		$v = trim( (string) ( $in[ $k ] ?? '' ) );
		$v = $rule[2] ? strtoupper( $v ) : $v;
		if ( '' !== $v && ! preg_match( $rule[0], $v ) ) {
			/* translators: 1: field name, 2: expected format */
			add_settings_error( 'xlse_consent', $k, sprintf( __( '%1$s should look like %2$s. It was not saved.', 'xllentech-lightweight-site-essentials' ), $names[ $k ], $rule[1] ) );
			$v = (string) ( $old[ $k ] ?? '' );
		}
		$out[ $k ] = $v;
	}
	$out['position'] = in_array( $in['position'] ?? '', [ 'left', 'right', 'center' ], true ) ? $in['position'] : $d['position'];
	$v = sanitize_textarea_field( $in['message'] ?? '' );
	// Store empty when it equals a built-in default, so the text follows the tracking level.
	$out['message'] = ( xlse_consent_texts( 'analytics' )['message'] === $v || xlse_consent_texts( 'ads' )['message'] === $v ) ? '' : $v;
	foreach ( [ 'accept_label', 'reject_label', 'policy_label' ] as $k ) {
		$out[ $k ] = sanitize_text_field( $in[ $k ] ?? '' ) ?: $d[ $k ];
	}
	$url               = trim( (string) ( $in['policy_url'] ?? '' ) );
	$out['policy_url'] = '' === $url ? '' : ( 0 === strpos( $url, '/' ) ? '/' . ltrim( sanitize_text_field( $url ), '/' ) : esc_url_raw( $url ) );
	$out['days']       = max( 1, min( 395, (int) ( $in['days'] ?? $d['days'] ) ) );

	$dom = strtolower( trim( (string) ( $in['cookie_domain'] ?? '' ) ) );
	$dom = preg_replace( '/[^a-z0-9.\-]/', '', $dom );
	if ( '' !== $dom ) {
		$dom  = '.' . ltrim( $dom, '.' );
		$host = '.' . strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		if ( substr( $host, -strlen( $dom ) ) !== $dom || substr_count( $dom, '.' ) < 2 ) {
			/* translators: %s: site host */
			add_settings_error( 'xlse_consent', 'domain', sprintf( __( 'The cookie domain must be this site’s domain or a parent of it (e.g. .example.com for %s). It was not saved.', 'xllentech-lightweight-site-essentials' ), ltrim( $host, '.' ) ) );
			$dom = (string) ( $old['cookie_domain'] ?? '' );
		}
	}
	$out['cookie_domain'] = $dom;

	if ( $out['enabled'] && '' === $out['ga_id'] && ( 'ads' !== $out['level'] || ( '' === $out['aw_id'] && '' === $out['fb_id'] && '' === $out['li_id'] ) ) ) {
		add_settings_error( 'xlse_consent', 'noid', __( 'Enabled, but no tracking ID is set — nothing is shown yet.', 'xllentech-lightweight-site-essentials' ), 'warning' );
	}
	return $out;
}

/** [xlse_cookie_settings label="Cookie Settings"] — link that reopens the choice (hidden while inactive). */
add_shortcode( 'xlse_cookie_settings', function ( $atts ) {
	$a = shortcode_atts( [ 'label' => __( 'Cookie Settings', 'xllentech-lightweight-site-essentials' ) ], $atts );
	return '<a class="xlse-settings-link" href="#cookie-settings">' . esc_html( $a['label'] ) . '</a>';
} );

add_action( 'wp_enqueue_scripts', function () {
	if ( ! xlse_consent_active() || is_admin() || is_user_logged_in() ) {
		return;
	}
	$s     = xlse_consent_settings();
	$ads   = 'ads' === $s['level'];
	$texts = xlse_consent_texts( $s['level'] );
	$prov  = array_filter( [ $s['aw_id'] ? 'Google Ads' : '', $s['fb_id'] ? 'Meta' : '', $s['li_id'] ? 'LinkedIn' : '' ] );
	$cfg   = [
		'level'   => $s['level'],
		'id'      => $s['ga_id'],
		'aw'      => $ads ? $s['aw_id'] : '',
		'fb'      => $ads ? $s['fb_id'] : '',
		'li'      => $ads ? $s['li_id'] : '',
		'domain'  => $s['cookie_domain'],
		'days'    => (int) $s['days'],
		'msg'     => '' !== $s['message'] ? $s['message'] : $texts['message'],
		'yes'     => $s['accept_label'],
		'no'      => $s['reject_label'],
		'plabel'  => $s['policy_label'],
		'policy'  => $s['policy_url'],
		'pos'     => $s['position'],
		't'       => [
			'all'    => __( 'Accept all', 'xllentech-lightweight-site-essentials' ),
			'none'   => __( 'Reject all', 'xllentech-lightweight-site-essentials' ),
			'manage' => __( 'Manage preferences', 'xllentech-lightweight-site-essentials' ),
			'save'   => __( 'Save my choices', 'xllentech-lightweight-site-essentials' ),
			'title'  => __( 'Cookie preferences', 'xllentech-lightweight-site-essentials' ),
			'intro'  => __( 'Choose which cookies you allow. You can change this at any time from the “Cookie Settings” link.', 'xllentech-lightweight-site-essentials' ),
			'always' => __( 'Always active', 'xllentech-lightweight-site-essentials' ),
			'close'  => __( 'Close', 'xllentech-lightweight-site-essentials' ),
			'cats'   => [
				[ 'e', __( 'Essential', 'xllentech-lightweight-site-essentials' ), __( 'Needed for the website to work, keep it secure and remember your cookie choice. They can’t be switched off.', 'xllentech-lightweight-site-essentials' ) ],
				[ 'a', __( 'Analytics', 'xllentech-lightweight-site-essentials' ), __( 'Help us understand how visitors use the website (Google Analytics), so we can improve it.', 'xllentech-lightweight-site-essentials' ) ],
				/* translators: %s: list of ad providers */
				[ 'm', __( 'Marketing', 'xllentech-lightweight-site-essentials' ), sprintf( __( 'Measure and improve our advertising%s. May be used to show you relevant ads on other websites.', 'xllentech-lightweight-site-essentials' ), $prov ? ' (' . implode( ', ', $prov ) . ')' : '' ) ],
			],
		],
	];

	$css = '.xlse-settings-link{display:none}.xlse-on .xlse-settings-link{display:inline}'
		. '.xlse,.xlse-panel{--_bg:var(--xlse-bg,#fff);--_tx:var(--xlse-text,#1f2328);--_bd:var(--xlse-border,#dcdfe4);--_ac:var(--xlse-accent,#1f2328);--_at:var(--xlse-accent-text,#fff);background:var(--_bg);color:var(--_tx);font:400 15px/1.55 var(--xlse-font,inherit);box-sizing:border-box}'
		. '.xlse{position:fixed;z-index:99990;left:16px;right:16px;bottom:16px;max-width:460px;padding:1.1rem 1.2rem;border-radius:var(--xlse-radius,18px);border:1px solid var(--_bd);box-shadow:0 18px 50px rgba(0,0,0,.18)}'
		. '.xlse[hidden],.xlse-panel[hidden],.xlse-overlay[hidden]{display:none}.xlse-text{margin:0 0 .9rem}.xlse a,.xlse-panel a{color:var(--xlse-link,var(--_ac));text-decoration:underline;text-underline-offset:3px}'
		. '.xlse-linkbtn{background:none;border:0;padding:0;margin:0;font:inherit;color:var(--xlse-link,var(--_ac));text-decoration:underline;text-underline-offset:3px;cursor:pointer}'
		. '.xlse-actions{display:flex;gap:.6rem}.xlse-btn{flex:1;min-height:44px;padding:.55rem 1rem;border-radius:999px;font:600 15px/1.2 var(--xlse-font,inherit);cursor:pointer;transition:background-color .2s,color .2s,border-color .2s,opacity .2s}'
		. '.xlse-btn.is-primary{background:var(--_ac);color:var(--_at);border:1.5px solid var(--_ac)}.xlse-btn.is-primary:hover{opacity:.9}'
		. '.xlse-btn.is-ghost{background:transparent;color:var(--_tx);border:1.5px solid var(--_bd)}.xlse-btn.is-ghost:hover{border-color:var(--_ac)}'
		. '.xlse-btn:focus-visible,.xlse-linkbtn:focus-visible,.xlse-x:focus-visible,.xlse-sw input:focus-visible+span{outline:3px solid var(--_ac);outline-offset:2px}'
		. '.xlse-overlay{position:fixed;inset:0;z-index:99991;background:rgba(0,0,0,.45)}'
		. '.xlse-panel{position:fixed;z-index:99992;top:0;right:0;bottom:0;width:min(440px,100%);display:flex;flex-direction:column;box-shadow:-10px 0 40px rgba(0,0,0,.25)}'
		. '.xlse-ph{display:flex;align-items:center;justify-content:space-between;padding:1.1rem 1.3rem;border-bottom:1px solid var(--_bd)}.xlse-ph h2{margin:0;font-size:1.15rem;line-height:1.3;color:inherit}'
		. '.xlse-x{background:none;border:0;font-size:1.6rem;line-height:1;color:inherit;cursor:pointer;padding:.2rem .4rem;border-radius:8px}'
		. '.xlse-pb{flex:1;overflow-y:auto;padding:1.1rem 1.3rem}.xlse-pb>p{margin:0 0 1rem}'
		. '.xlse-cat{border:1px solid var(--_bd);border-radius:14px;padding:.9rem 1rem;margin-bottom:.7rem}.xlse-ch{display:flex;align-items:center;justify-content:space-between;gap:1rem;font-weight:600}.xlse-cat p{margin:.4rem 0 0;font-size:.9em;opacity:.85}'
		. '.xlse-always{font-size:.85em;font-weight:600;color:var(--xlse-link,var(--_ac))}'
		. '.xlse-sw{position:relative;display:inline-flex;flex-shrink:0;cursor:pointer}.xlse-sw input{position:absolute;z-index:1;opacity:0;width:100%;height:100%;margin:0;cursor:pointer}'
		. '.xlse-sw span{width:44px;height:26px;border-radius:99px;background:var(--_bd);position:relative;transition:background-color .2s}.xlse-sw span:after{content:"";position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.3);transition:transform .2s}'
		. '.xlse-sw input:checked+span{background:var(--_ac)}.xlse-sw input:checked+span:after{transform:translateX(18px)}'
		. '.xlse-pf{padding:1rem 1.3rem;border-top:1px solid var(--_bd);display:grid;gap:.6rem}.xlse-pf .xlse-actions{display:flex}'
		. '@media(min-width:782px){.xlse.is-left{left:24px;right:auto;bottom:24px}.xlse.is-right{right:24px;left:auto;bottom:24px}.xlse.is-center{left:50%;right:auto;transform:translateX(-50%);width:calc(100% - 48px);bottom:24px}}'
		. '@media(prefers-reduced-motion:reduce){.xlse-sw span,.xlse-sw span:after,.xlse-btn{transition:none}}';
	xlse_add_inline_css( $css, 'xlse-consent' );

	$js = <<<'JS'
(function(c){var d=document,w=window,K='xlse_consent',ads=c.level==='ads',T=c.t,el,pn,ov,decided=false,
st={a:false,m:false},L={g:false,ga:false,aw:false,fb:false,li:false};
d.documentElement.classList.add('xlse-on');
function parse(v){if(!v)return null;if(v==='yes')return{a:true,m:ads};if(v==='no')return{a:false,m:false};return{a:/a1/.test(v),m:ads&&/m1/.test(v)}}
function get(){var x=d.cookie.match(/(?:^|; )xlse_consent=([a-z0-9]+)/);return x?parse(x[1]):null}
function set(s){d.cookie=K+'=a'+(s.a?1:0)+'m'+(s.m?1:0)+';path=/;max-age='+(c.days*86400)+';SameSite=Lax'+(c.domain?';domain='+c.domain:'')+(location.protocol==='https:'?';Secure':'')}
function emit(){w.xlseConsent={analytics:st.a,marketing:st.m};try{d.dispatchEvent(new CustomEvent('xlse:consent',{detail:w.xlseConsent}))}catch(e){}}
function cs(){var m=st.m?'granted':'denied';return{analytics_storage:st.a?'granted':'denied',ad_storage:m,ad_user_data:m,ad_personalization:m}}
function apply(){var gid=c.id||c.aw;
if(gid&&(st.a||st.m)){if(!L.g){L.g=true;w.dataLayer=w.dataLayer||[];w.gtag=function(){dataLayer.push(arguments)};gtag('consent','default',cs());gtag('js',new Date());var s=d.createElement('script');s.async=true;s.src='https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(gid);d.head.appendChild(s)}else{gtag('consent','update',cs())}
if(c.id&&!L.ga&&st.a){L.ga=true;w['ga-disable-'+c.id]=false;gtag('config',c.id)}
if(c.aw&&!L.aw&&st.m){L.aw=true;gtag('config',c.aw)}}
if(c.fb&&st.m&&!L.fb){L.fb=true;!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(w,d,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init',c.fb);fbq('track','PageView')}
if(c.li&&st.m&&!L.li){L.li=true;w._linkedin_partner_id=c.li;w._linkedin_data_partner_ids=w._linkedin_data_partner_ids||[];w._linkedin_data_partner_ids.push(c.li);var l=d.createElement('script');l.async=true;l.src='https://snap.licdn.com/li.lms-analytics/insight.min.js';d.head.appendChild(l)}
emit()}
function clear(){var h=location.hostname.split('.');d.cookie.split('; ').forEach(function(x){var n=x.split('=')[0];if(!/^(_ga|_gid|_gat|_gcl|_fbp|_fbc|li_fat_id|_uet)/.test(n))return;d.cookie=n+'=;path=/;max-age=0';for(var i=0;i<h.length-1;i++){d.cookie=n+'=;path=/;max-age=0;domain=.'+h.slice(i).join('.')}})}
function hide(){if(el)el.hidden=true;if(pn){pn.hidden=true;ov.hidden=true}}
function choose(s){var was={a:st.a,m:st.m};st={a:!!s.a,m:ads&&!!s.m};decided=true;set(st);hide();
var revoked=(was.a&&!st.a)||(was.m&&!st.m);
if(revoked&&(L.g||L.fb||L.li)){if(w.gtag)gtag('consent','update',cs());if(c.id)w['ga-disable-'+c.id]=!st.a;clear();location.reload();return}
if(!st.a&&!st.m)clear();apply()}
function btn(label,cls,fn){var x=d.createElement('button');x.type='button';x.className='xlse-btn '+cls;x.textContent=label;x.addEventListener('click',fn);return x}
function show(){if(el)el.remove();el=d.createElement('div');el.className='xlse is-'+c.pos;el.setAttribute('role','region');el.setAttribute('aria-label','Cookie consent');
var p=d.createElement('p');p.className='xlse-text';p.appendChild(d.createTextNode(c.msg+' '));
if(c.policy){var a=d.createElement('a');a.href=c.policy;a.textContent=c.plabel;p.appendChild(a)}
if(ads){if(c.policy)p.appendChild(d.createTextNode(' · '));var mb=d.createElement('button');mb.type='button';mb.className='xlse-linkbtn';mb.textContent=T.manage;mb.addEventListener('click',openPanel);p.appendChild(mb)}
var b=d.createElement('div');b.className='xlse-actions';
b.appendChild(btn(ads?T.none:c.no,'is-ghost',function(){choose({a:false,m:false})}));
b.appendChild(btn(ads?T.all:c.yes,'is-primary',function(){choose({a:true,m:true})}));
el.appendChild(p);el.appendChild(b);d.body.appendChild(el)}
function openPanel(){if(!pn){ov=d.createElement('div');ov.className='xlse-overlay';ov.addEventListener('click',closePanel);
pn=d.createElement('div');pn.className='xlse-panel';pn.setAttribute('role','dialog');pn.setAttribute('aria-modal','true');pn.setAttribute('aria-labelledby','xlse-pt');
var hd=d.createElement('div');hd.className='xlse-ph';var h=d.createElement('h2');h.id='xlse-pt';h.textContent=T.title;var x=d.createElement('button');x.type='button';x.className='xlse-x';x.setAttribute('aria-label',T.close);x.textContent='\u00d7';x.addEventListener('click',closePanel);hd.appendChild(h);hd.appendChild(x);
var bd=d.createElement('div');bd.className='xlse-pb';var ip=d.createElement('p');ip.textContent=T.intro+' ';if(c.policy){var pa=d.createElement('a');pa.href=c.policy;pa.textContent=c.plabel;ip.appendChild(pa)}bd.appendChild(ip);
T.cats.forEach(function(k){var cat=d.createElement('div');cat.className='xlse-cat';var ch=d.createElement('div');ch.className='xlse-ch';var nm=d.createElement('span');nm.textContent=k[1];ch.appendChild(nm);
if(k[0]==='e'){var al=d.createElement('span');al.className='xlse-always';al.textContent=T.always;ch.appendChild(al)}else{var lb=d.createElement('label');lb.className='xlse-sw';var cb=d.createElement('input');cb.type='checkbox';cb.setAttribute('role','switch');cb.setAttribute('aria-label',k[1]);cb.dataset.k=k[0];var sp=d.createElement('span');lb.appendChild(cb);lb.appendChild(sp);ch.appendChild(lb)}
var ds=d.createElement('p');ds.textContent=k[2];cat.appendChild(ch);cat.appendChild(ds);bd.appendChild(cat)});
var ft=d.createElement('div');ft.className='xlse-pf';var row=d.createElement('div');row.className='xlse-actions';
row.appendChild(btn(T.none,'is-ghost',function(){choose({a:false,m:false})}));row.appendChild(btn(T.all,'is-primary',function(){choose({a:true,m:true})}));
ft.appendChild(row);ft.appendChild(btn(T.save,'is-ghost',function(){var v={};pn.querySelectorAll('input[data-k]').forEach(function(i){v[i.dataset.k]=i.checked});choose(v)}));
pn.appendChild(hd);pn.appendChild(bd);pn.appendChild(ft);pn.addEventListener('keydown',function(e){if(e.key==='Escape')closePanel()});d.body.appendChild(ov);d.body.appendChild(pn)}
pn.querySelectorAll('input[data-k]').forEach(function(i){i.checked=i.dataset.k==='a'?st.a:st.m});
if(el)el.hidden=true;ov.hidden=false;pn.hidden=false;var f=pn.querySelector('input[data-k]');f&&f.focus()}
function closePanel(){pn.hidden=true;ov.hidden=true;if(!decided&&el)el.hidden=false}
function open(){if(ads){openPanel()}else{show();var f=el.querySelector('.is-primary');f&&f.focus()}}
w.xlseOpenPreferences=open;
d.addEventListener('click',function(e){var t=e.target.closest&&e.target.closest('a[href$="#cookie-settings"]');if(t){e.preventDefault();open()}});
function start(){var v=get(),gpc=!!navigator.globalPrivacyControl;
if(v){decided=true;st=v;if(!st.a&&!st.m)clear();apply()}
else{st={a:false,m:false};clear();apply();if(!gpc)show()}}
start();
})(%s);
JS;
	xlse_add_inline_js( sprintf( $js, wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) ), 'xlse-consent' );
} );

/* Cookies & Analytics tab: show the advertising fields only for the "Analytics + Advertising" level. */
add_action( 'admin_enqueue_scripts', function () {
	if ( 'cookies' === xlse_admin_current_tab() ) {
		xlse_add_inline_js( <<<'JS'
document.querySelectorAll('input[name="xlse_consent[level]"]').forEach(function(r){r.addEventListener('change',function(){document.querySelector('.xlse-ads-fields').style.display=this.value==='ads'?'':'none'})});
JS );
	}
} );

function xlse_render_cookies_tab() {
	$s          = xlse_consent_settings();
	$n          = 'xlse_consent';
	$raw_policy = (string) ( get_option( 'xlse_consent', [] )['policy_url'] ?? '' );
	$tx         = xlse_consent_texts( $s['level'] );
	settings_errors( 'xlse_consent' );
	?>
	<p style="max-width:850px">Google Analytics — and optionally advertising tags — behind a small consent banner. Nothing loads from Google, Meta or LinkedIn until the visitor clicks Accept. Visitors can change their choice any time via a link to <code>#cookie-settings</code> (or the <code>[xlse_cookie_settings]</code> shortcode). Browsers sending Global Privacy Control are treated as &ldquo;Reject&rdquo;. <strong>Logged-in users are never tracked</strong> — preview in a private window.</p>
	<p><strong>Status:</strong> <?php echo xlse_consent_active() ? '<span style="color:#008a20">● Active — ' . ( 'ads' === $s['level'] ? 'Analytics + Advertising' : 'Analytics only' ) . '</span>' : '<span style="color:#787c82">○ Off — no banner, no tracking</span>'; ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'xlse_consent_group' ); ?>
		<h2 class="title">Tracking</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row">Banner &amp; tracking</th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[enabled]" value="1" <?php checked( $s['enabled'], 1 ); ?>> Enable the cookie banner and tracking</label></td></tr>
			<tr><th scope="row">Tracking level</th>
				<td><fieldset>
					<label style="display:block;margin-bottom:.4rem"><input type="radio" name="<?php echo esc_attr( $n ); ?>[level]" value="analytics" <?php checked( $s['level'], 'analytics' ); ?>> <strong>Analytics only</strong> — Google Analytics with a simple Accept / Reject. Advertising signals are always denied.</label>
					<label style="display:block"><input type="radio" name="<?php echo esc_attr( $n ); ?>[level]" value="ads" <?php checked( $s['level'], 'ads' ); ?>> <strong>Analytics + Advertising</strong> — Google Consent Mode v2 ad signals, optional Google Ads / Meta / LinkedIn tags, and separate Analytics and Marketing choices with a &ldquo;Manage preferences&rdquo; panel. Use this to measure ad conversions.</label>
				</fieldset></td></tr>
			<tr><th scope="row"><label for="xlse-ga">Google Analytics ID</label></th>
				<td><input id="xlse-ga" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[ga_id]" value="<?php echo esc_attr( $s['ga_id'] ); ?>" placeholder="G-XXXXXXXXXX">
				<p class="description">Measurement ID (<code>G-…</code>) or Google tag ID (<code>GT-…</code>). Don&rsquo;t also load Analytics from another plugin (e.g. Site Kit), or it will run without consent.</p></td></tr>
		</table>

		<div class="xlse-ads-fields"<?php echo 'ads' === $s['level'] ? '' : ' style="display:none"'; ?>>
		<h2 class="title">Advertising <span style="font-weight:400;font-size:13px">(loaded only with Marketing consent)</span></h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row"><label for="xlse-aw">Google Ads ID</label></th>
				<td><input id="xlse-aw" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[aw_id]" value="<?php echo esc_attr( $s['aw_id'] ); ?>" placeholder="AW-123456789">
				<p class="description">Optional. Not needed if your Google Ads conversions are imported from Google Analytics key events.</p></td></tr>
			<tr><th scope="row"><label for="xlse-fb">Meta Pixel ID</label></th>
				<td><input id="xlse-fb" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[fb_id]" value="<?php echo esc_attr( $s['fb_id'] ); ?>" placeholder="123456789012345"></td></tr>
			<tr><th scope="row"><label for="xlse-li">LinkedIn Partner ID</label></th>
				<td><input id="xlse-li" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[li_id]" value="<?php echo esc_attr( $s['li_id'] ); ?>" placeholder="1234567"></td></tr>
		</table>
		</div>

		<h2 class="title">Consent cookie</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row"><label for="xlse-dom">Cookie domain</label></th>
				<td><input id="xlse-dom" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[cookie_domain]" value="<?php echo esc_attr( $s['cookie_domain'] ); ?>" placeholder=".<?php echo esc_attr( preg_replace( '/^(www|new|staging)\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ); ?>">
				<p class="description">Optional. Set to your main domain (with a leading dot) to share the visitor&rsquo;s choice with subdomains, e.g. an app at <code>app.example.com</code>. Empty = this site only. Apps can read <code>xlse_consent</code> (<code>a1m0</code> = analytics yes, marketing no).</p></td></tr>
			<tr><th scope="row"><label for="xlse-days">Remember choice for</label></th>
				<td><input id="xlse-days" class="small-text" type="number" min="1" max="395" name="<?php echo esc_attr( $n ); ?>[days]" value="<?php echo esc_attr( $s['days'] ); ?>"> days</td></tr>
		</table>

		<h2 class="title">Banner</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row"><label for="xlse-msg">Banner text</label></th>
				<td><textarea id="xlse-msg" class="large-text" rows="2" name="<?php echo esc_attr( $n ); ?>[message]" placeholder="<?php echo esc_attr( $tx['message'] ); ?>"><?php echo esc_textarea( $s['message'] ); ?></textarea>
				<p class="description">Leave empty to use the default text for the tracking level (shown in grey).</p></td></tr>
			<tr><th scope="row">Button labels</th>
				<td><label>Accept <input style="width:8rem" type="text" name="<?php echo esc_attr( $n ); ?>[accept_label]" value="<?php echo esc_attr( $s['accept_label'] ); ?>"></label>&nbsp;
				<label>Reject <input style="width:8rem" type="text" name="<?php echo esc_attr( $n ); ?>[reject_label]" value="<?php echo esc_attr( $s['reject_label'] ); ?>"></label>
				<p class="description">Used in Analytics-only mode. Analytics + Advertising mode uses &ldquo;Accept all&rdquo;, &ldquo;Reject all&rdquo; and &ldquo;Manage preferences&rdquo;.</p></td></tr>
			<tr><th scope="row"><label for="xlse-url">Policy link</label></th>
				<td><input id="xlse-url" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[policy_url]" value="<?php echo esc_attr( $raw_policy ); ?>" placeholder="<?php echo esc_attr( $s['policy_url'] ?: '/cookie-policy/' ); ?>">
				<input style="width:10rem" type="text" name="<?php echo esc_attr( $n ); ?>[policy_label]" value="<?php echo esc_attr( $s['policy_label'] ); ?>" aria-label="Policy link text">
				<p class="description">Leave the URL empty to use the WordPress privacy policy page.</p></td></tr>
			<tr><th scope="row">Position (desktop)</th>
				<td><select name="<?php echo esc_attr( $n ); ?>[position]">
					<option value="left" <?php selected( $s['position'], 'left' ); ?>>Bottom left</option>
					<option value="right" <?php selected( $s['position'], 'right' ); ?>>Bottom right</option>
					<option value="center" <?php selected( $s['position'], 'center' ); ?>>Bottom center</option>
				</select></td></tr>
		</table>
		<?php submit_button(); ?>
	</form>
	<p class="description" style="max-width:850px">Theme styling: override <code>--xlse-bg</code>, <code>--xlse-text</code>, <code>--xlse-border</code>, <code>--xlse-accent</code>, <code>--xlse-accent-text</code>, <code>--xlse-link</code>, <code>--xlse-font</code>, <code>--xlse-radius</code>.</p>
	<?php
}
