<?php
/**
 * Admin look: one stylesheet for every Site Essentials screen (the section tabs and the Enquiries list/detail).
 * Loaded only on those screens, and every selector is scoped to the body class `xlse-admin`,
 * so the rest of the WordPress dashboard is never restyled.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** True on the plugin's own admin screens. */
function xlse_is_admin_screen() {
	if ( '' !== xlse_admin_current_tab() ) {
		return true;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	return $screen && defined( 'XLSE_ENQ' ) && XLSE_ENQ === $screen->post_type;
}

add_filter( 'admin_body_class', function ( $classes ) {
	return xlse_is_admin_screen() ? $classes . ' xlse-admin' : $classes;
} );

add_action( 'admin_enqueue_scripts', function () {
	if ( xlse_is_admin_screen() ) {
		xlse_add_inline_css( xlse_admin_css() );
	}
}, 5 );

/** The admin stylesheet. Colours: ink #0a0d12, Signal Lime #b8f23e, deep green #4d7a0c, slate greys. */
function xlse_admin_css() {
	return <<<'CSS'
body.xlse-admin{background:#f3f5f8}
.xlse-admin #wpcontent{padding-left:24px}
.xlse-admin .wrap{margin:18px 24px 0 4px;color:#1e2632}
.xlse-admin .wrap .description,.xlse-admin .wrap p.description{color:#5b6678}

/* Header banner */
.xlse-admin .xlse-hero{clear:both;position:relative;overflow:hidden;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem 1.5rem;margin:0;padding:22px 26px;border-radius:16px 16px 0 0;background:#0a0d12;background-image:radial-gradient(circle at 92% -40%,rgba(184,242,62,.28),transparent 55%),radial-gradient(circle at -5% 130%,rgba(184,242,62,.10),transparent 45%),linear-gradient(135deg,#131a23 0%,#0a0d12 60%);color:#fff}
.xlse-admin .xlse-hero:after{content:"";position:absolute;inset:0;background-image:linear-gradient(rgba(255,255,255,.035) 1px,transparent 1px),linear-gradient(90deg,rgba(255,255,255,.035) 1px,transparent 1px);background-size:28px 28px;pointer-events:none}
.xlse-admin .xlse-hero>*{position:relative;z-index:1}
.xlse-admin .xlse-brand{display:flex;align-items:center;gap:16px;min-width:0}
.xlse-admin .xlse-logo{flex:none;display:grid;place-items:center;width:52px;height:52px;border-radius:14px;background:#b8f23e;color:#0a0d12;box-shadow:0 8px 24px -8px rgba(184,242,62,.65)}
.xlse-admin .xlse-logo .dashicons{width:28px;height:28px;font-size:28px}
.xlse-admin .xlse-eyebrow{margin:0 0 4px;font-size:11px;font-weight:600;letter-spacing:.09em;text-transform:uppercase;color:#b8f23e}
.xlse-admin .xlse-hero h1{margin:0;padding:0;font-size:26px;font-weight:700;line-height:1.15;color:#fff}
.xlse-admin .xlse-meta{display:flex;align-items:center;flex-wrap:wrap;gap:8px;font-size:13px}
.xlse-admin .xlse-pill{display:inline-flex;align-items:center;gap:5px;padding:4px 11px;border-radius:999px;border:1px solid rgba(255,255,255,.18);background:rgba(255,255,255,.06);color:#e6ebf1;font-size:12px;font-weight:600;line-height:1.4}
.xlse-admin .xlse-pill.is-lime{border-color:#b8f23e;background:#b8f23e;color:#0a0d12}
.xlse-admin .xlse-pill .dashicons{width:14px;height:14px;font-size:14px}
.xlse-admin .xlse-meta a{color:#c9d1dc;text-decoration:none;border-bottom:1px solid rgba(201,209,220,.4)}
.xlse-admin .xlse-meta a:hover,.xlse-admin .xlse-meta a:focus{color:#b8f23e;border-color:#b8f23e;box-shadow:none}

/* Section navigation */
.xlse-admin .xlse-nav{display:flex;flex-wrap:wrap;gap:0;margin:0 0 22px;padding:6px 8px 0;border:1px solid #dfe4eb;border-top:0;border-radius:0 0 16px 16px;background:#fff;box-shadow:0 1px 2px rgba(10,13,18,.04);scrollbar-width:thin}
.xlse-admin .xlse-nav a{display:inline-flex;align-items:center;gap:5px;flex:none;padding:11px 9px 13px;border-bottom:3px solid transparent;color:#5b6678;font-size:13px;font-weight:500;text-decoration:none;white-space:nowrap;transition:color .15s,border-color .15s,background-color .15s}
.xlse-admin .xlse-nav a .dashicons{width:18px;height:18px;font-size:18px;color:#8a94a6;transition:color .15s}
.xlse-admin .xlse-nav a:hover{color:#0a0d12;background:#f6f7f9}
.xlse-admin .xlse-nav a:hover .dashicons{color:#4d7a0c}
.xlse-admin .xlse-nav a:focus{outline:2px solid #4d7a0c;outline-offset:-2px;box-shadow:none}
.xlse-admin .xlse-nav a.is-active{color:#0a0d12;font-weight:600;border-bottom-color:#b8f23e}
.xlse-admin .xlse-nav a.is-active .dashicons{color:#4d7a0c}
.xlse-admin .xlse-nav .xlse-count{display:inline-grid;place-items:center;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:#d63638;color:#fff;font-size:11px;font-weight:600;line-height:1;box-sizing:border-box}
.xlse-admin hr.wp-header-end{margin:0;border:0}

/* Section headings */
.xlse-admin .wrap h2.title,.xlse-admin .wrap h2:not(.screen-reader-text):not(.nav-tab-wrapper){display:flex;align-items:center;gap:10px;margin:30px 0 10px;font-size:16px;font-weight:700;color:#0a0d12}
.xlse-admin .wrap h2.title:before,.xlse-admin .wrap h2:not(.screen-reader-text):not(.nav-tab-wrapper):before{content:"";flex:none;width:4px;height:18px;border-radius:2px;background:#b8f23e;box-shadow:0 0 0 1px #9fd52b inset}
.xlse-admin .postbox h2:before,.xlse-admin .postbox h2.hndle:before{display:none}
.xlse-admin .wrap>p,.xlse-admin .wrap form>p{max-width:880px;line-height:1.6}

/* Cards: settings tables, .card, export box */
.xlse-admin .form-table{width:100%;margin:8px 0 22px;border:1px solid #dfe4eb;border-radius:14px;border-collapse:separate;border-spacing:0;background:#fff;box-shadow:0 1px 2px rgba(10,13,18,.04),0 8px 24px -18px rgba(10,13,18,.18);overflow:hidden}
.xlse-admin .form-table th{width:220px;padding:20px 12px 20px 24px;color:#0a0d12;font-weight:600}
.xlse-admin .form-table td{padding:16px 24px 16px 12px}
.xlse-admin .form-table tr+tr>th,.xlse-admin .form-table tr+tr>td{border-top:1px solid #eef1f5}
.xlse-admin .form-table td p.description{margin-top:6px}
.xlse-admin .card,.xlse-admin .xlse-panel{max-width:none;margin:0 0 20px;padding:20px 24px;border:1px solid #dfe4eb;border-radius:14px;background:#fff;box-shadow:0 1px 2px rgba(10,13,18,.04),0 8px 24px -18px rgba(10,13,18,.18)}
.xlse-admin .xlse-panel p{margin:0 0 12px;max-width:none}
.xlse-admin .xlse-panel form{display:flex;flex-wrap:wrap;align-items:center;gap:10px}
.xlse-admin .xlse-panel .xlse-panel-label{font-weight:600;color:#0a0d12}

/* Data tables */
.xlse-admin .widefat{border:1px solid #dfe4eb;border-radius:14px;border-collapse:separate;border-spacing:0;background:#fff;box-shadow:0 1px 2px rgba(10,13,18,.04);overflow:hidden}
.xlse-admin .widefat thead th,.xlse-admin .widefat thead td,.xlse-admin .widefat tfoot th,.xlse-admin .widefat tfoot td{background:#f6f7f9;color:#5b6678;font-size:12px;font-weight:600;letter-spacing:.03em;text-transform:uppercase}
.xlse-admin .widefat thead th a,.xlse-admin .widefat tfoot th a{color:#5b6678}
.xlse-admin .widefat td,.xlse-admin .widefat th{padding-top:12px;padding-bottom:12px}
.xlse-admin .widefat tbody tr:hover>*{background:#f9fbf4}
.xlse-admin .striped>tbody>:nth-child(odd){background:#fbfcfd}
.xlse-admin .tablenav{margin:10px 0}

/* Fields */
.xlse-admin .wrap input[type=text],.xlse-admin .wrap input[type=email],.xlse-admin .wrap input[type=url],.xlse-admin .wrap input[type=password],.xlse-admin .wrap input[type=number],.xlse-admin .wrap input[type=date],.xlse-admin .wrap input[type=search],.xlse-admin .wrap select,.xlse-admin .wrap textarea{border:1px solid #c9d1dc;border-radius:8px;background-color:#fff;color:#1e2632;box-shadow:none;transition:border-color .15s,box-shadow .15s}
.xlse-admin .wrap input[type=text],.xlse-admin .wrap input[type=email],.xlse-admin .wrap input[type=url],.xlse-admin .wrap input[type=password],.xlse-admin .wrap input[type=number],.xlse-admin .wrap input[type=date],.xlse-admin .wrap input[type=search],.xlse-admin .wrap select{min-height:36px}
.xlse-admin .wrap input:focus,.xlse-admin .wrap select:focus,.xlse-admin .wrap textarea:focus{border-color:#4d7a0c;box-shadow:0 0 0 3px rgba(184,242,62,.55);outline:0}
.xlse-admin .wrap input[type=checkbox],.xlse-admin .wrap input[type=radio]{border-color:#9aa4b2}
.xlse-admin .wrap input[type=checkbox]:checked{border-color:#0a0d12}
.xlse-admin .wrap input[type=radio]:checked{border-color:#0a0d12}
.xlse-admin .wrap input[type=radio]:checked:before{background:#0a0d12}
.xlse-admin .wrap code{padding:2px 6px;border-radius:5px;background:#eef1f5;color:#0a0d12}

/* Buttons */
.xlse-admin .wrap .button:not(.button-link),.xlse-admin #poststuff .button:not(.button-link){min-height:36px;padding:0 16px;border-radius:9px;border-color:#c9d1dc;background:#fff;color:#0a0d12;font-weight:500;line-height:34px;transition:background-color .15s,border-color .15s,box-shadow .15s,transform .15s}
.xlse-admin .wrap .button:not(.button-link):hover,.xlse-admin #poststuff .button:not(.button-link):hover{border-color:#0a0d12;background:#f6f7f9;color:#0a0d12}
.xlse-admin .wrap .button-primary,.xlse-admin #poststuff .button-primary{border-color:#0a0d12!important;background:#0a0d12!important;color:#fff!important;font-weight:600}
.xlse-admin .wrap .button-primary:hover,.xlse-admin #poststuff .button-primary:hover{border-color:#1e2632!important;background:#1e2632!important;color:#b8f23e!important;transform:translateY(-1px);box-shadow:0 8px 18px -10px rgba(10,13,18,.6)}
.xlse-admin .wrap .button:focus,.xlse-admin #poststuff .button:focus{outline:0;box-shadow:0 0 0 3px rgba(184,242,62,.7)}
.xlse-admin .wrap .button-link{color:#3f6d00}
.xlse-admin .wrap p.submit{margin-top:6px;padding-top:0}
.xlse-admin .wrap a:not(.button):not(.xlse-nav-link):not(.xlse-meta-link){color:#3f6d00}
.xlse-admin .wrap a:not(.button):not(.xlse-nav-link):not(.xlse-meta-link):hover{color:#0a0d12}
.xlse-admin .wrap .row-actions a{color:#3f6d00}
.xlse-admin .wrap .row-actions .trash a,.xlse-admin .wrap .row-actions .delete a{color:#b32d2e}

/* Notices */
.xlse-admin .notice,.xlse-admin div.updated,.xlse-admin div.error{border-radius:10px;border-top:1px solid #dfe4eb;border-right:1px solid #dfe4eb;border-bottom:1px solid #dfe4eb;box-shadow:0 1px 2px rgba(10,13,18,.04)}
.xlse-admin .notice-success,.xlse-admin div.updated{border-left-color:#4d7a0c}

/* Spam tab layer badges */
.xlse-admin .xlse-layer h3 span:first-child{background:#0a0d12;color:#b8f23e}
.xlse-admin .xlse-stat b{color:#0a0d12}

/* Enquiry detail screen */
.xlse-admin.post-php .wrap>h1.wp-heading-inline,.xlse-admin.post-php .wrap>.page-title-action{display:none}
.xlse-admin #poststuff .postbox{border:1px solid #dfe4eb;border-radius:14px;box-shadow:0 1px 2px rgba(10,13,18,.04);overflow:hidden}
.xlse-admin #poststuff .postbox-header{border-bottom-color:#eef1f5;background:#f6f7f9}
.xlse-admin #poststuff .postbox-header h2{font-size:14px;font-weight:700;color:#0a0d12}
.xlse-admin .subsubsub{margin:0 0 8px}
.xlse-admin .subsubsub a.current{color:#0a0d12}

@media (max-width:782px){
.xlse-admin #wpcontent{padding-left:10px}
.xlse-admin .wrap{margin:12px 12px 0 0}
.xlse-admin .xlse-hero{padding:18px;border-radius:14px 14px 0 0}
.xlse-admin .xlse-hero h1{font-size:21px}
.xlse-admin .xlse-nav{flex-wrap:nowrap;overflow-x:auto}
.xlse-admin .xlse-logo{width:44px;height:44px}
.xlse-admin .form-table th{width:auto;padding:16px 16px 4px}
.xlse-admin .form-table td{padding:4px 16px 16px}
.xlse-admin .form-table tr+tr>td{border-top:0}
}
@media (prefers-reduced-motion:reduce){.xlse-admin .xlse-nav a,.xlse-admin .wrap .button{transition:none}.xlse-admin .wrap .button-primary:hover{transform:none}}
CSS;
}
