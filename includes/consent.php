<?php
/**
 * Cookie consent + Google Analytics, with optional advertising tracking.
 *
 * Tracking level:
 * - "analytics" (default): Google Analytics only. One Accept / Reject choice. Ad signals always denied.
 * - "ads": Analytics + Advertising. Categories Essential / Analytics / Marketing with a preferences panel,
 *   Google Consent Mode v2 ad signals (ad_storage, ad_user_data, ad_personalization), optional Google Ads,
 *   Meta Pixel and LinkedIn Insight tags (loaded only with Marketing consent), and optional Google
 *   "Advanced" consent mode (cookieless pings before consent, for conversion modelling).
 *
 * Consent modes: region (default — ask first in listed countries, opt-out notice elsewhere), optin, optout.
 * Country comes from Cloudflare's /cdn-cgi/trace in the browser (page-cache safe). Test with ?cc-country=DE.
 *
 * - Choice stored in a first-party `lse_consent` cookie (strictly necessary): "a1m0" = analytics yes, marketing no.
 *   Optional cookie domain (e.g. .example.com) shares the choice with subdomains such as an app.
 * - Links to #cookie-settings (or [lse_cookie_settings]) reopen the choice. JS: window.lseOpenPreferences().
 * - window.lseConsent = {analytics, marketing}; `lse:consent` event on document with the same detail.
 * - Withdrawing consent disables the tags and deletes their first-party cookies.
 * - Global Privacy Control = reject unless the visitor opts in. Logged-in users are never tracked.
 * - Styling via CSS variables (--lse-bg, --lse-text, --lse-border, --lse-accent, --lse-accent-text,
 *   --lse-link, --lse-font, --lse-radius).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** EU 27 + EEA (IS, LI, NO) + United Kingdom + Switzerland. */
function lse_default_countries() {
	return 'AT BE BG HR CY CZ DK EE FI FR DE GR HU IE IT LV LT LU MT NL PL PT RO SK SI ES SE IS LI NO GB CH';
}

function lse_consent_defaults() {
	return [
		'enabled'      => 0,
		'level'        => 'analytics',   // analytics | ads
		'ga_id'        => '',
		'aw_id'        => '',
		'fb_id'        => '',
		'li_id'        => '',
		'advanced'     => 0,
		'mode'         => 'region',
		'countries'    => lse_default_countries(),
		'unknown'      => 'optin',
		'message'      => '',            // empty = default text for the level
		'notice'       => '',
		'accept_label' => __( 'Accept', 'lightweight-site-essentials' ),
		'reject_label' => __( 'Reject', 'lightweight-site-essentials' ),
		'ok_label'     => __( 'OK', 'lightweight-site-essentials' ),
		'policy_label' => __( 'Cookie Policy', 'lightweight-site-essentials' ),
		'policy_url'   => '',
		'cookie_domain' => '',
		'days'         => 180,
		'position'     => 'left',
	];
}

/** Default banner texts per level. */
function lse_consent_texts( $level ) {
	if ( 'ads' === $level ) {
		return [
			'message' => __( 'We use cookies to understand how our website is used and to measure our advertising. Essential cookies are always on.', 'lightweight-site-essentials' ),
			'notice'  => __( 'We use cookies to understand how our website is used and to measure our advertising. You can opt out at any time.', 'lightweight-site-essentials' ),
		];
	}
	return [
		'message' => __( 'We use cookies to understand how our website is used and to improve it. Essential cookies are always on.', 'lightweight-site-essentials' ),
		'notice'  => __( 'We use cookies to understand how our website is used and to improve it. You can opt out at any time.', 'lightweight-site-essentials' ),
	];
}

function lse_consent_settings() {
	$s = wp_parse_args( (array) get_option( 'lse_consent', [] ), lse_consent_defaults() );
	if ( '' === $s['policy_url'] ) {
		$pid             = (int) get_option( 'wp_page_for_privacy_policy' );
		$s['policy_url'] = $pid ? (string) get_permalink( $pid ) : '';
	}
	return $s;
}

function lse_consent_active() {
	$s = lse_consent_settings();
	if ( empty( $s['enabled'] ) ) {
		return false;
	}
	return '' !== $s['ga_id'] || ( 'ads' === $s['level'] && ( '' !== $s['aw_id'] || '' !== $s['fb_id'] || '' !== $s['li_id'] ) );
}

add_action( 'admin_init', function () {
	register_setting( 'lse_consent_group', 'lse_consent', [ 'type' => 'array', 'sanitize_callback' => 'lse_consent_sanitize', 'default' => [] ] );
} );

function lse_consent_sanitize( $in ) {
	return lse_sanitize_once( 'lse_consent', $in, 'lse_consent_sanitize_inner' );
}

function lse_consent_sanitize_inner( $in ) {
	$in  = is_array( $in ) ? $in : [];
	$d   = lse_consent_defaults();
	$old = (array) get_option( 'lse_consent', [] );
	$out = [
		'enabled'  => empty( $in['enabled'] ) ? 0 : 1,
		'level'    => 'ads' === ( $in['level'] ?? '' ) ? 'ads' : 'analytics',
		'advanced' => empty( $in['advanced'] ) ? 0 : 1,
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
			add_settings_error( 'lse_consent', $k, sprintf( __( '%1$s should look like %2$s. It was not saved.', 'lightweight-site-essentials' ), $names[ $k ], $rule[1] ) );
			$v = (string) ( $old[ $k ] ?? '' );
		}
		$out[ $k ] = $v;
	}
	$out['mode']     = in_array( $in['mode'] ?? '', [ 'region', 'optin', 'optout' ], true ) ? $in['mode'] : $d['mode'];
	$out['unknown']  = in_array( $in['unknown'] ?? '', [ 'optin', 'optout' ], true ) ? $in['unknown'] : $d['unknown'];
	$out['position'] = in_array( $in['position'] ?? '', [ 'left', 'right', 'center' ], true ) ? $in['position'] : $d['position'];
	preg_match_all( '/\b[A-Za-z]{2}\b/', (string) ( $in['countries'] ?? '' ), $m );
	$codes            = array_values( array_unique( array_map( 'strtoupper', $m[0] ) ) );
	$out['countries'] = $codes ? implode( ' ', $codes ) : $d['countries'];
	foreach ( [ 'message', 'notice' ] as $k ) {
		$v = sanitize_textarea_field( $in[ $k ] ?? '' );
		// Store empty when it equals a built-in default, so the text follows the tracking level.
		$out[ $k ] = ( $v === lse_consent_texts( 'analytics' )[ $k ] || $v === lse_consent_texts( 'ads' )[ $k ] ) ? '' : $v;
	}
	foreach ( [ 'accept_label', 'reject_label', 'ok_label', 'policy_label' ] as $k ) {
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
			add_settings_error( 'lse_consent', 'domain', sprintf( __( 'The cookie domain must be this site’s domain or a parent of it (e.g. .example.com for %s). It was not saved.', 'lightweight-site-essentials' ), ltrim( $host, '.' ) ) );
			$dom = (string) ( $old['cookie_domain'] ?? '' );
		}
	}
	$out['cookie_domain'] = $dom;

	if ( $out['enabled'] && '' === $out['ga_id'] && ( 'ads' !== $out['level'] || ( '' === $out['aw_id'] && '' === $out['fb_id'] && '' === $out['li_id'] ) ) ) {
		add_settings_error( 'lse_consent', 'noid', __( 'Enabled, but no tracking ID is set — nothing is shown yet.', 'lightweight-site-essentials' ), 'warning' );
	}
	return $out;
}

/** [lse_cookie_settings label="Cookie Settings"] — link that reopens the choice (hidden while inactive). */
add_shortcode( 'lse_cookie_settings', function ( $atts ) {
	$a = shortcode_atts( [ 'label' => __( 'Cookie Settings', 'lightweight-site-essentials' ) ], $atts );
	return '<a class="lse-settings-link" href="#cookie-settings">' . esc_html( $a['label'] ) . '</a>';
} );

add_action( 'wp_footer', function () {
	if ( ! lse_consent_active() || is_admin() || is_user_logged_in() ) {
		return;
	}
	$s     = lse_consent_settings();
	$ads   = 'ads' === $s['level'];
	$texts = lse_consent_texts( $s['level'] );
	$prov  = array_filter( [ $s['aw_id'] ? 'Google Ads' : '', $s['fb_id'] ? 'Meta' : '', $s['li_id'] ? 'LinkedIn' : '' ] );
	$cfg   = [
		'level'   => $s['level'],
		'id'      => $s['ga_id'],
		'aw'      => $ads ? $s['aw_id'] : '',
		'fb'      => $ads ? $s['fb_id'] : '',
		'li'      => $ads ? $s['li_id'] : '',
		'adv'     => $ads && $s['advanced'] ? 1 : 0,
		'domain'  => $s['cookie_domain'],
		'days'    => (int) $s['days'],
		'mode'    => $s['mode'],
		'list'    => explode( ' ', $s['countries'] ),
		'unknown' => $s['unknown'],
		'msg'     => '' !== $s['message'] ? $s['message'] : $texts['message'],
		'notice'  => '' !== $s['notice'] ? $s['notice'] : $texts['notice'],
		'yes'     => $s['accept_label'],
		'no'      => $s['reject_label'],
		'ok'      => $s['ok_label'],
		'plabel'  => $s['policy_label'],
		'policy'  => $s['policy_url'],
		'pos'     => $s['position'],
		't'       => [
			'all'    => __( 'Accept all', 'lightweight-site-essentials' ),
			'none'   => __( 'Reject all', 'lightweight-site-essentials' ),
			'manage' => __( 'Manage preferences', 'lightweight-site-essentials' ),
			'save'   => __( 'Save my choices', 'lightweight-site-essentials' ),
			'title'  => __( 'Cookie preferences', 'lightweight-site-essentials' ),
			'intro'  => __( 'Choose which cookies you allow. You can change this at any time from the “Cookie Settings” link.', 'lightweight-site-essentials' ),
			'always' => __( 'Always active', 'lightweight-site-essentials' ),
			'close'  => __( 'Close', 'lightweight-site-essentials' ),
			'cats'   => [
				[ 'e', __( 'Essential', 'lightweight-site-essentials' ), __( 'Needed for the website to work, keep it secure and remember your cookie choice. They can’t be switched off.', 'lightweight-site-essentials' ) ],
				[ 'a', __( 'Analytics', 'lightweight-site-essentials' ), __( 'Help us understand how visitors use the website (Google Analytics), so we can improve it.', 'lightweight-site-essentials' ) ],
				/* translators: %s: list of ad providers */
				[ 'm', __( 'Marketing', 'lightweight-site-essentials' ), sprintf( __( 'Measure and improve our advertising%s. May be used to show you relevant ads on other websites.', 'lightweight-site-essentials' ), $prov ? ' (' . implode( ', ', $prov ) . ')' : '' ) ],
			],
		],
	];

	$css = '.lse-settings-link{display:none}.lse-on .lse-settings-link{display:inline}'
		. '.lse,.lse-panel{--_bg:var(--lse-bg,#fff);--_tx:var(--lse-text,#1f2328);--_bd:var(--lse-border,#dcdfe4);--_ac:var(--lse-accent,#1f2328);--_at:var(--lse-accent-text,#fff);background:var(--_bg);color:var(--_tx);font:400 15px/1.55 var(--lse-font,inherit);box-sizing:border-box}'
		. '.lse{position:fixed;z-index:99990;left:16px;right:16px;bottom:16px;max-width:460px;padding:1.1rem 1.2rem;border-radius:var(--lse-radius,18px);border:1px solid var(--_bd);box-shadow:0 18px 50px rgba(0,0,0,.18)}'
		. '.lse[hidden],.lse-panel[hidden],.lse-overlay[hidden]{display:none}.lse-text{margin:0 0 .9rem}.lse a,.lse-panel a{color:var(--lse-link,var(--_ac));text-decoration:underline;text-underline-offset:3px}'
		. '.lse-linkbtn{background:none;border:0;padding:0;margin:0;font:inherit;color:var(--lse-link,var(--_ac));text-decoration:underline;text-underline-offset:3px;cursor:pointer}'
		. '.lse-actions{display:flex;gap:.6rem}.lse-btn{flex:1;min-height:44px;padding:.55rem 1rem;border-radius:999px;font:600 15px/1.2 var(--lse-font,inherit);cursor:pointer;transition:background-color .2s,color .2s,border-color .2s,opacity .2s}'
		. '.lse-btn.is-primary{background:var(--_ac);color:var(--_at);border:1.5px solid var(--_ac)}.lse-btn.is-primary:hover{opacity:.9}'
		. '.lse-btn.is-ghost{background:transparent;color:var(--_tx);border:1.5px solid var(--_bd)}.lse-btn.is-ghost:hover{border-color:var(--_ac)}'
		. '.lse-btn:focus-visible,.lse-linkbtn:focus-visible,.lse-x:focus-visible,.lse-sw input:focus-visible+span{outline:3px solid var(--_ac);outline-offset:2px}'
		. '.lse-overlay{position:fixed;inset:0;z-index:99991;background:rgba(0,0,0,.45)}'
		. '.lse-panel{position:fixed;z-index:99992;top:0;right:0;bottom:0;width:min(440px,100%);display:flex;flex-direction:column;box-shadow:-10px 0 40px rgba(0,0,0,.25)}'
		. '.lse-ph{display:flex;align-items:center;justify-content:space-between;padding:1.1rem 1.3rem;border-bottom:1px solid var(--_bd)}.lse-ph h2{margin:0;font-size:1.15rem;line-height:1.3;color:inherit}'
		. '.lse-x{background:none;border:0;font-size:1.6rem;line-height:1;color:inherit;cursor:pointer;padding:.2rem .4rem;border-radius:8px}'
		. '.lse-pb{flex:1;overflow-y:auto;padding:1.1rem 1.3rem}.lse-pb>p{margin:0 0 1rem}'
		. '.lse-cat{border:1px solid var(--_bd);border-radius:14px;padding:.9rem 1rem;margin-bottom:.7rem}.lse-ch{display:flex;align-items:center;justify-content:space-between;gap:1rem;font-weight:600}.lse-cat p{margin:.4rem 0 0;font-size:.9em;opacity:.85}'
		. '.lse-always{font-size:.85em;font-weight:600;color:var(--lse-link,var(--_ac))}'
		. '.lse-sw{position:relative;display:inline-flex;flex-shrink:0;cursor:pointer}.lse-sw input{position:absolute;z-index:1;opacity:0;width:100%;height:100%;margin:0;cursor:pointer}'
		. '.lse-sw span{width:44px;height:26px;border-radius:99px;background:var(--_bd);position:relative;transition:background-color .2s}.lse-sw span:after{content:"";position:absolute;top:3px;left:3px;width:20px;height:20px;border-radius:50%;background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.3);transition:transform .2s}'
		. '.lse-sw input:checked+span{background:var(--_ac)}.lse-sw input:checked+span:after{transform:translateX(18px)}'
		. '.lse-pf{padding:1rem 1.3rem;border-top:1px solid var(--_bd);display:grid;gap:.6rem}.lse-pf .lse-actions{display:flex}'
		. '@media(min-width:782px){.lse.is-left{left:24px;right:auto;bottom:24px}.lse.is-right{right:24px;left:auto;bottom:24px}.lse.is-center{left:50%;right:auto;transform:translateX(-50%);width:calc(100% - 48px);bottom:24px}}'
		. '@media(prefers-reduced-motion:reduce){.lse-sw span,.lse-sw span:after,.lse-btn{transition:none}}';
	printf( "<style id=\"lse-css\">%s</style>\n", wp_strip_all_tags( $css ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS built from constants, no user input.

	$js = <<<'JS'
(function(c){var d=document,w=window,K='lse_consent',ads=c.level==='ads',T=c.t,el,pn,ov,optin=true,decided=false,
st={a:false,m:false},L={g:false,ga:false,aw:false,fb:false,li:false};
d.documentElement.classList.add('lse-on');
function parse(v){if(!v)return null;if(v==='yes')return{a:true,m:ads};if(v==='no')return{a:false,m:false};return{a:/a1/.test(v),m:ads&&/m1/.test(v)}}
function get(){var x=d.cookie.match(/(?:^|; )lse_consent=([a-z0-9]+)/);return x?parse(x[1]):null}
function set(s){d.cookie=K+'=a'+(s.a?1:0)+'m'+(s.m?1:0)+';path=/;max-age='+(c.days*86400)+';SameSite=Lax'+(c.domain?';domain='+c.domain:'')+(location.protocol==='https:'?';Secure':'')}
function emit(){w.lseConsent={analytics:st.a,marketing:st.m};try{d.dispatchEvent(new CustomEvent('lse:consent',{detail:w.lseConsent}))}catch(e){}}
function cs(){var m=st.m?'granted':'denied';return{analytics_storage:st.a?'granted':'denied',ad_storage:m,ad_user_data:m,ad_personalization:m}}
function apply(){var gid=c.id||c.aw;
if(gid&&(st.a||st.m||c.adv)){if(!L.g){L.g=true;w.dataLayer=w.dataLayer||[];w.gtag=function(){dataLayer.push(arguments)};gtag('consent','default',cs());gtag('js',new Date());var s=d.createElement('script');s.async=true;s.src='https://www.googletagmanager.com/gtag/js?id='+encodeURIComponent(gid);d.head.appendChild(s)}else{gtag('consent','update',cs())}
if(c.id&&!L.ga&&(st.a||c.adv)){L.ga=true;w['ga-disable-'+c.id]=false;gtag('config',c.id)}
if(c.aw&&!L.aw&&(st.m||c.adv)){L.aw=true;gtag('config',c.aw)}}
if(c.fb&&st.m&&!L.fb){L.fb=true;!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(w,d,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init',c.fb);fbq('track','PageView')}
if(c.li&&st.m&&!L.li){L.li=true;w._linkedin_partner_id=c.li;w._linkedin_data_partner_ids=w._linkedin_data_partner_ids||[];w._linkedin_data_partner_ids.push(c.li);var l=d.createElement('script');l.async=true;l.src='https://snap.licdn.com/li.lms-analytics/insight.min.js';d.head.appendChild(l)}
emit()}
function clear(){var h=location.hostname.split('.');d.cookie.split('; ').forEach(function(x){var n=x.split('=')[0];if(!/^(_ga|_gid|_gat|_gcl|_fbp|_fbc|li_fat_id|_uet)/.test(n))return;d.cookie=n+'=;path=/;max-age=0';for(var i=0;i<h.length-1;i++){d.cookie=n+'=;path=/;max-age=0;domain=.'+h.slice(i).join('.')}})}
function hide(){if(el)el.hidden=true;if(pn){pn.hidden=true;ov.hidden=true}}
function choose(s){var was={a:st.a,m:st.m};st={a:!!s.a,m:ads&&!!s.m};decided=true;set(st);hide();
var revoked=(was.a&&!st.a)||(was.m&&!st.m);
if(revoked&&(L.g||L.fb||L.li)){if(w.gtag)gtag('consent','update',cs());if(c.id)w['ga-disable-'+c.id]=!st.a;clear();location.reload();return}
if(!st.a&&!st.m)clear();apply()}
function btn(label,cls,fn){var x=d.createElement('button');x.type='button';x.className='lse-btn '+cls;x.textContent=label;x.addEventListener('click',fn);return x}
function show(){if(el)el.remove();el=d.createElement('div');el.className='lse is-'+c.pos+(optin?'':' is-notice');el.setAttribute('role','region');el.setAttribute('aria-label','Cookie consent');
var p=d.createElement('p');p.className='lse-text';p.appendChild(d.createTextNode((optin?c.msg:c.notice)+' '));
if(c.policy){var a=d.createElement('a');a.href=c.policy;a.textContent=c.plabel;p.appendChild(a)}
if(ads){if(c.policy)p.appendChild(d.createTextNode(' · '));var mb=d.createElement('button');mb.type='button';mb.className='lse-linkbtn';mb.textContent=T.manage;mb.addEventListener('click',openPanel);p.appendChild(mb)}
var b=d.createElement('div');b.className='lse-actions';
b.appendChild(btn(ads?T.none:c.no,'is-ghost',function(){choose({a:false,m:false})}));
b.appendChild(btn(ads?(optin?T.all:c.ok):(optin?c.yes:c.ok),'is-primary',function(){choose({a:true,m:true})}));
el.appendChild(p);el.appendChild(b);d.body.appendChild(el)}
function openPanel(){if(!pn){ov=d.createElement('div');ov.className='lse-overlay';ov.addEventListener('click',closePanel);
pn=d.createElement('div');pn.className='lse-panel';pn.setAttribute('role','dialog');pn.setAttribute('aria-modal','true');pn.setAttribute('aria-labelledby','lse-pt');
var hd=d.createElement('div');hd.className='lse-ph';var h=d.createElement('h2');h.id='lse-pt';h.textContent=T.title;var x=d.createElement('button');x.type='button';x.className='lse-x';x.setAttribute('aria-label',T.close);x.textContent='\u00d7';x.addEventListener('click',closePanel);hd.appendChild(h);hd.appendChild(x);
var bd=d.createElement('div');bd.className='lse-pb';var ip=d.createElement('p');ip.textContent=T.intro+' ';if(c.policy){var pa=d.createElement('a');pa.href=c.policy;pa.textContent=c.plabel;ip.appendChild(pa)}bd.appendChild(ip);
T.cats.forEach(function(k){var cat=d.createElement('div');cat.className='lse-cat';var ch=d.createElement('div');ch.className='lse-ch';var nm=d.createElement('span');nm.textContent=k[1];ch.appendChild(nm);
if(k[0]==='e'){var al=d.createElement('span');al.className='lse-always';al.textContent=T.always;ch.appendChild(al)}else{var lb=d.createElement('label');lb.className='lse-sw';var cb=d.createElement('input');cb.type='checkbox';cb.setAttribute('role','switch');cb.setAttribute('aria-label',k[1]);cb.dataset.k=k[0];var sp=d.createElement('span');lb.appendChild(cb);lb.appendChild(sp);ch.appendChild(lb)}
var ds=d.createElement('p');ds.textContent=k[2];cat.appendChild(ch);cat.appendChild(ds);bd.appendChild(cat)});
var ft=d.createElement('div');ft.className='lse-pf';var row=d.createElement('div');row.className='lse-actions';
row.appendChild(btn(T.none,'is-ghost',function(){choose({a:false,m:false})}));row.appendChild(btn(T.all,'is-primary',function(){choose({a:true,m:true})}));
ft.appendChild(row);ft.appendChild(btn(T.save,'is-ghost',function(){var v={};pn.querySelectorAll('input[data-k]').forEach(function(i){v[i.dataset.k]=i.checked});choose(v)}));
pn.appendChild(hd);pn.appendChild(bd);pn.appendChild(ft);pn.addEventListener('keydown',function(e){if(e.key==='Escape')closePanel()});d.body.appendChild(ov);d.body.appendChild(pn)}
pn.querySelectorAll('input[data-k]').forEach(function(i){i.checked=i.dataset.k==='a'?st.a:st.m});
if(el)el.hidden=true;ov.hidden=false;pn.hidden=false;var f=pn.querySelector('input[data-k]');f&&f.focus()}
function closePanel(){pn.hidden=true;ov.hidden=true;if(!decided&&el)el.hidden=false}
function open(){if(ads){openPanel()}else{show();var f=el.querySelector('.is-primary');f&&f.focus()}}
w.lseOpenPreferences=open;
d.addEventListener('click',function(e){var t=e.target.closest&&e.target.closest('a[href$="#cookie-settings"]');if(t){e.preventDefault();open()}});
function start(cc){optin=c.mode==='optin'||(c.mode==='region'&&(cc?c.list.indexOf(cc)>-1:c.unknown==='optin'));
var v=get(),gpc=!!navigator.globalPrivacyControl;
if(v){decided=true;st=v;if(!st.a&&!st.m)clear();apply()}
else if(optin||gpc){st={a:false,m:false};clear();apply();if(!gpc)show()}
else{st={a:true,m:ads};apply();show()}}
if(c.mode!=='region'){start(null);return}
var q=(location.search.match(/[?&]cc-country=([A-Za-z]{2})/)||[])[1];if(q){start(q.toUpperCase());return}
var ss;try{ss=sessionStorage.getItem('lse_cc')}catch(e){}if(ss){start(ss==='XX'?null:ss);return}
var done=false;function fin(cc){if(done)return;done=true;try{sessionStorage.setItem('lse_cc',cc||'XX')}catch(e){}start(cc)}
setTimeout(function(){fin(null)},2500);
fetch('/cdn-cgi/trace',{credentials:'omit'}).then(function(r){return r.ok?r.text():''}).then(function(t){var m=t.match(/^loc=([A-Z]{2})$/m);fin(m&&m[1]!=='XX'?m[1]:null)},function(){fin(null)});
})(%s);
JS;
	wp_print_inline_script_tag( sprintf( $js, wp_json_encode( $cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) ), [ 'id' => 'lse-js' ] );
}, 30 );

function lse_render_cookies_tab() {
	$s          = lse_consent_settings();
	$n          = 'lse_consent';
	$raw_policy = (string) ( get_option( 'lse_consent', [] )['policy_url'] ?? '' );
	$tx         = lse_consent_texts( $s['level'] );
	settings_errors( 'lse_consent' );
	$modes = [
		'region' => '<strong>By region (recommended)</strong> — ask first only in the countries below; elsewhere tracking runs with an opt-out notice',
		'optin'  => '<strong>Ask everyone first</strong> — nothing loads until visitors accept (strictest, least data)',
		'optout' => '<strong>Notice for everyone</strong> — tracking runs for all visitors, with an opt-out notice',
	];
	?>
	<p style="max-width:850px">Google Analytics — and optionally advertising tags — behind a small consent banner. Nothing loads from Google, Meta or LinkedIn until the rules below allow it. Visitors can change their choice any time via a link to <code>#cookie-settings</code> (or the <code>[lse_cookie_settings]</code> shortcode). Browsers sending Global Privacy Control are treated as &ldquo;Reject&rdquo;. <strong>Logged-in users are never tracked</strong> — preview in a private window, and add <code>?cc-country=DE</code> or <code>?cc-country=US</code> to a URL to simulate a country.</p>
	<p><strong>Status:</strong> <?php echo lse_consent_active() ? '<span style="color:#008a20">● Active — ' . ( 'ads' === $s['level'] ? 'Analytics + Advertising' : 'Analytics only' ) . '</span>' : '<span style="color:#787c82">○ Off — no banner, no tracking</span>'; ?></p>
	<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
		<?php settings_fields( 'lse_consent_group' ); ?>
		<h2 class="title">Tracking</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row">Banner &amp; tracking</th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[enabled]" value="1" <?php checked( $s['enabled'], 1 ); ?>> Enable the cookie banner and tracking</label></td></tr>
			<tr><th scope="row">Tracking level</th>
				<td><fieldset>
					<label style="display:block;margin-bottom:.4rem"><input type="radio" name="<?php echo esc_attr( $n ); ?>[level]" value="analytics" <?php checked( $s['level'], 'analytics' ); ?>> <strong>Analytics only</strong> — Google Analytics with a simple Accept / Reject. Advertising signals are always denied.</label>
					<label style="display:block"><input type="radio" name="<?php echo esc_attr( $n ); ?>[level]" value="ads" <?php checked( $s['level'], 'ads' ); ?>> <strong>Analytics + Advertising</strong> — Google Consent Mode v2 ad signals, optional Google Ads / Meta / LinkedIn tags, and separate Analytics and Marketing choices with a &ldquo;Manage preferences&rdquo; panel. Use this to measure ad conversions.</label>
				</fieldset></td></tr>
			<tr><th scope="row"><label for="lse-ga">Google Analytics ID</label></th>
				<td><input id="lse-ga" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[ga_id]" value="<?php echo esc_attr( $s['ga_id'] ); ?>" placeholder="G-XXXXXXXXXX">
				<p class="description">Measurement ID (<code>G-…</code>) or Google tag ID (<code>GT-…</code>). Don&rsquo;t also load Analytics from another plugin (e.g. Site Kit), or it will run without consent.</p></td></tr>
		</table>

		<div class="lse-ads-fields"<?php echo 'ads' === $s['level'] ? '' : ' style="display:none"'; ?>>
		<h2 class="title">Advertising <span style="font-weight:400;font-size:13px">(loaded only with Marketing consent)</span></h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row"><label for="lse-aw">Google Ads ID</label></th>
				<td><input id="lse-aw" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[aw_id]" value="<?php echo esc_attr( $s['aw_id'] ); ?>" placeholder="AW-123456789">
				<p class="description">Optional. Not needed if your Google Ads conversions are imported from Google Analytics key events.</p></td></tr>
			<tr><th scope="row"><label for="lse-fb">Meta Pixel ID</label></th>
				<td><input id="lse-fb" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[fb_id]" value="<?php echo esc_attr( $s['fb_id'] ); ?>" placeholder="123456789012345"></td></tr>
			<tr><th scope="row"><label for="lse-li">LinkedIn Partner ID</label></th>
				<td><input id="lse-li" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[li_id]" value="<?php echo esc_attr( $s['li_id'] ); ?>" placeholder="1234567"></td></tr>
			<tr><th scope="row">Google consent mode</th>
				<td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[advanced]" value="1" <?php checked( $s['advanced'], 1 ); ?>> Advanced: load Google tags before consent and send cookieless pings</label>
				<p class="description">Lets Google model conversions from visitors who decline (needs enough traffic). No cookies are set without consent, but some EU regulators question sending any data before consent. Off = Basic mode: nothing loads from Google until consent.</p></td></tr>
		</table>
		</div>

		<h2 class="title">Consent rules</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row">Consent mode</th>
				<td><fieldset><?php foreach ( $modes as $k => $label ) : ?>
					<label style="display:block;margin-bottom:.4rem"><input type="radio" name="<?php echo esc_attr( $n ); ?>[mode]" value="<?php echo esc_attr( $k ); ?>" <?php checked( $s['mode'], $k ); ?>> <?php echo wp_kses( $label, [ 'strong' => [] ] ); ?></label>
				<?php endforeach; ?></fieldset></td></tr>
			<tr><th scope="row"><label for="lse-countries">Ask-first countries</label></th>
				<td><textarea id="lse-countries" class="large-text code" rows="2" name="<?php echo esc_attr( $n ); ?>[countries]"><?php echo esc_textarea( $s['countries'] ); ?></textarea>
				<p class="description">Two-letter country codes separated by spaces. Default: EU, EEA, United Kingdom and Switzerland. Country detection needs the site to be proxied through Cloudflare.</p></td></tr>
			<tr><th scope="row">Country unknown</th>
				<td><label style="margin-right:1.2rem"><input type="radio" name="<?php echo esc_attr( $n ); ?>[unknown]" value="optin" <?php checked( $s['unknown'], 'optin' ); ?>> Ask first (safer)</label>
				<label><input type="radio" name="<?php echo esc_attr( $n ); ?>[unknown]" value="optout" <?php checked( $s['unknown'], 'optout' ); ?>> Opt-out notice</label></td></tr>
			<tr><th scope="row"><label for="lse-dom">Cookie domain</label></th>
				<td><input id="lse-dom" class="regular-text code" type="text" name="<?php echo esc_attr( $n ); ?>[cookie_domain]" value="<?php echo esc_attr( $s['cookie_domain'] ); ?>" placeholder=".<?php echo esc_attr( preg_replace( '/^(www|new|staging)\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ); ?>">
				<p class="description">Optional. Set to your main domain (with a leading dot) to share the visitor&rsquo;s choice with subdomains, e.g. an app at <code>app.example.com</code>. Empty = this site only. Apps can read <code>lse_consent</code> (<code>a1m0</code> = analytics yes, marketing no).</p></td></tr>
			<tr><th scope="row"><label for="lse-days">Remember choice for</label></th>
				<td><input id="lse-days" class="small-text" type="number" min="1" max="395" name="<?php echo esc_attr( $n ); ?>[days]" value="<?php echo esc_attr( $s['days'] ); ?>"> days</td></tr>
		</table>

		<h2 class="title">Banner</h2>
		<table class="form-table" role="presentation" style="max-width:960px">
			<tr><th scope="row"><label for="lse-msg">Ask-first text</label></th>
				<td><textarea id="lse-msg" class="large-text" rows="2" name="<?php echo esc_attr( $n ); ?>[message]" placeholder="<?php echo esc_attr( $tx['message'] ); ?>"><?php echo esc_textarea( $s['message'] ); ?></textarea></td></tr>
			<tr><th scope="row"><label for="lse-notice">Opt-out notice text</label></th>
				<td><textarea id="lse-notice" class="large-text" rows="2" name="<?php echo esc_attr( $n ); ?>[notice]" placeholder="<?php echo esc_attr( $tx['notice'] ); ?>"><?php echo esc_textarea( $s['notice'] ); ?></textarea>
				<p class="description">Leave empty to use the default text for the tracking level (shown in grey).</p></td></tr>
			<tr><th scope="row">Button labels</th>
				<td><label>Accept <input style="width:8rem" type="text" name="<?php echo esc_attr( $n ); ?>[accept_label]" value="<?php echo esc_attr( $s['accept_label'] ); ?>"></label>&nbsp;
				<label>Reject <input style="width:8rem" type="text" name="<?php echo esc_attr( $n ); ?>[reject_label]" value="<?php echo esc_attr( $s['reject_label'] ); ?>"></label>&nbsp;
				<label>Notice OK <input style="width:8rem" type="text" name="<?php echo esc_attr( $n ); ?>[ok_label]" value="<?php echo esc_attr( $s['ok_label'] ); ?>"></label>
				<p class="description">Used in Analytics-only mode. Analytics + Advertising mode uses &ldquo;Accept all&rdquo;, &ldquo;Reject all&rdquo; and &ldquo;Manage preferences&rdquo;.</p></td></tr>
			<tr><th scope="row"><label for="lse-url">Policy link</label></th>
				<td><input id="lse-url" class="regular-text" type="text" name="<?php echo esc_attr( $n ); ?>[policy_url]" value="<?php echo esc_attr( $raw_policy ); ?>" placeholder="<?php echo esc_attr( $s['policy_url'] ?: '/cookie-policy/' ); ?>">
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
	<?php ob_start(); ?>document.querySelectorAll('input[name="lse_consent[level]"]').forEach(function(r){r.addEventListener('change',function(){document.querySelector('.lse-ads-fields').style.display=this.value==='ads'?'':'none'})});<?php wp_print_inline_script_tag( ob_get_clean() ); ?>
	<p class="description" style="max-width:850px">Theme styling: override <code>--lse-bg</code>, <code>--lse-text</code>, <code>--lse-border</code>, <code>--lse-accent</code>, <code>--lse-accent-text</code>, <code>--lse-link</code>, <code>--lse-font</code>, <code>--lse-radius</code>.</p>
	<?php
}
