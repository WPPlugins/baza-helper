<?php
/**
 * Redirects: who asks for the addresses that do not exist.
 *
 * Tells the visitor of a missing address from a crawler by the `User-Agent` (and, for scanners, by what is asked for), names the crawler
 * (Google's ad bot, Googlebot, Bing, an AI crawler, an SEO service, a scanner of leaks and logins...) and, for the search engines that
 * publish how to check them, finds out whether the visitor really is that crawler (a reverse DNS lookup that is confirmed forward, as Google
 * and Bing describe it). The brand marks are from Simple Icons (CC0, see assets/images/NOTICE.md); the other icons are the plugin's own set.
 *
 * @package BazaHelper
 */

namespace BazaHelper\Redirects;

defined( 'ABSPATH' ) || exit;

final class Agents {

	/** The kinds that matter at once: a missing page found by the crawler that decides whether an ad runs or a page is listed. */
	public const CRITICAL = array( 'adsbot', 'googlebot' );

	/**
	 * Brand marks (Simple Icons, CC0): 24 x 24 paths and the brand colour.
	 *
	 * @return array<string,array{color:string,path:string}>
	 */
	private static function marks(): array {
		return array(
		'google' => array(
			'color' => '#4285F4',
			'path'  => 'M12.48 10.92v3.28h7.84c-.24 1.84-.853 3.187-1.787 4.133-1.147 1.147-2.933 2.4-6.053 2.4-4.827 0-8.6-3.893-8.6-8.72s3.773-8.72 8.6-8.72c2.6 0 4.507 1.027 5.907 2.347l2.307-2.307C18.747 1.44 16.133 0 12.48 0 5.867 0 .307 5.387.307 12s5.56 12 12.173 12c3.573 0 6.267-1.173 8.373-3.36 2.16-2.16 2.84-5.213 2.84-7.667 0-.76-.053-1.467-.173-2.053H12.48z',
		),
		'googleads' => array(
			'color' => '#4285F4',
			'path'  => 'M3.9998 22.9291C1.7908 22.9291 0 21.1383 0 18.9293s1.7908-3.9998 3.9998-3.9998 3.9998 1.7908 3.9998 3.9998-1.7908 3.9998-3.9998 3.9998zm19.4643-6.0004L15.4632 3.072C14.3586 1.1587 11.9121.5028 9.9988 1.6074S7.4295 5.1585 8.5341 7.0718l8.0009 13.8567c1.1046 1.9133 3.5511 2.5679 5.4644 1.4646 1.9134-1.1046 2.568-3.5511 1.4647-5.4644zM7.5137 4.8438L1.5645 15.1484A4.5 4.5 0 0 1 4 14.4297c2.5597-.0075 4.6248 2.1585 4.4941 4.7148l3.2168-5.5723-3.6094-6.25c-.4499-.7793-.6322-1.6394-.5878-2.4784z',
		),
		'duckduckgo' => array(
			'color' => '#DE5833',
			'path'  => 'M12 0C5.373 0 0 5.373 0 12s5.373 12 12 12 12-5.373 12-12S18.627 0 12 0zm0 23C5.925 23 1 18.074 1 12S5.926 1 12 1s11 4.925 11 11-4.925 11-11 11zm10.219-11c0 4.805-3.317 8.833-7.786 9.925-.27-.521-.53-1.017-.749-1.438.645.249 1.93.718 2.208.615.376-.144.282-3.149-.14-3.245-.338-.075-1.632.837-2.141 1.209l.034.156c.078.397.144.993.03 1.247-.001.004-.002.01-.004.013a.218.218 0 0 1-.068.088c-.284.188-1.081.284-1.503.188a.516.516 0 0 1-.064-.02c-.694.396-2.01 1.109-2.25.971-.329-.188-.377-2.676-.329-3.288.035-.46 1.653.286 2.442.679.174-.163.602-.272.98-.31-.57-1.389-.99-2.977-.733-4.105 0 .002.002.002.002.002.356.248 2.73 1.05 3.91 1.027 1.18-.024 3.114-.743 2.903-1.323-.212-.58-2.135.51-4.142.324-1.486-.138-1.748-.804-1.42-1.29.414-.611 1.168.116 2.411-.256 1.245-.371 2.987-1.035 3.632-1.397 1.494-.833-.625-1.177-1.125-.947-.474.22-2.123.637-2.889.82.428-1.516-.603-4.149-1.757-5.3-.376-.376-.951-.612-1.603-.736-.25-.344-.654-.671-1.225-.977a5.772 5.772 0 0 0-3.595-.584l-.024.004-.034.004.004.002c-.148.028-.237.08-.357.098.148.016.705.276 1.057.418-.174.068-.412.108-.596.184a.828.828 0 0 0-.204.056c-.173.08-.303.375-.3.515.84-.086 2.082-.026 2.991.246-.644.09-1.235.258-1.661.482-.016.008-.03.018-.048.028-.054.02-.106.042-.152.066-1.367.72-1.971 2.405-1.611 4.424.323 1.824 1.665 8.088 2.29 11.064-3.973-1.4-6.822-5.186-6.822-9.639C1.781 6.356 6.356 1.781 12 1.781S22.219 6.356 22.219 12zM9.095 9.581a.758.758 0 1 0 0 1.516.758.758 0 0 0 0-1.516zm.338.702a.196.196 0 1 1 0-.392.196.196 0 0 1 0 .392zm4.724-1.043a.65.65 0 1 0 0 1.299.65.65 0 0 0 0-1.3zm.29.601a.168.168 0 1 1 0-.336.168.168 0 0 1 0 .336zM9.313 8.146s-.571-.26-1.125.09c-.554.348-.534.704-.534.704s-.294-.656.49-.978c.786-.32 1.17.184 1.17.184zm5.236-.052s-.41-.234-.73-.23c-.654.008-.831.296-.831.296s.11-.688.945-.55a.84.84 0 0 1 .616.484z',
		),
		'baidu' => array(
			'color' => '#2932E1',
			'path'  => 'M9.154 0C7.71 0 6.54 1.658 6.54 3.707c0 2.051 1.171 3.71 2.615 3.71 1.446 0 2.614-1.659 2.614-3.71C11.768 1.658 10.6 0 9.154 0zm7.025.594C14.86.58 13.347 2.589 13.2 3.927c-.187 1.745.25 3.487 2.179 3.735 1.933.25 3.175-1.806 3.422-3.364.252-1.555-.995-3.364-2.362-3.674a1.218 1.218 0 0 0-.261-.03zM3.582 5.535a2.811 2.811 0 0 0-.156.008c-2.118.19-2.428 3.24-2.428 3.24-.287 1.41.686 4.425 3.297 3.864 2.617-.561 2.262-3.68 2.183-4.362-.125-1.018-1.292-2.773-2.896-2.75zm16.534 1.753c-2.308 0-2.617 2.119-2.617 3.616 0 1.43.121 3.425 2.988 3.362 2.867-.063 2.553-3.238 2.553-3.988 0-.745-.62-2.99-2.924-2.99zm-8.264 2.478c-1.424.014-2.708.925-3.323 1.947-1.118 1.868-2.863 3.05-3.112 3.363-.25.309-3.61 2.116-2.864 5.42.746 3.301 3.365 3.237 3.365 3.237s1.93.19 4.171-.31c2.24-.495 4.17.123 4.17.123s5.233 1.748 6.665-1.616c1.43-3.364-.808-5.109-.808-5.109s-2.99-2.306-4.736-4.798c-1.072-1.665-2.348-2.268-3.528-2.257zm-2.234 3.84l1.542.024v8.197H7.758c-1.47-.291-2.055-1.292-2.13-1.462-.072-.173-.488-.976-.268-2.343.635-2.049 2.447-2.196 2.447-2.196h1.81zm3.964 2.39v3.881c.096.413.612.488.612.488h1.614v-4.343h1.689v5.782h-3.915c-1.517-.39-1.59-1.465-1.59-1.465v-4.317zm-5.458 1.147c-.66.197-.978.708-1.05.928-.076.22-.247.78-.1 1.269.294 1.095 1.248 1.144 1.248 1.144h1.37v-3.34z',
		),
		'apple' => array(
			'color' => '#111111',
			'path'  => 'M12.152 6.896c-.948 0-2.415-1.078-3.96-1.04-2.04.027-3.91 1.183-4.961 3.014-2.117 3.675-.546 9.103 1.519 12.09 1.013 1.454 2.208 3.09 3.792 3.039 1.52-.065 2.09-.987 3.935-.987 1.831 0 2.35.987 3.96.948 1.637-.026 2.676-1.48 3.676-2.948 1.156-1.688 1.636-3.325 1.662-3.415-.039-.013-3.182-1.221-3.22-4.857-.026-3.04 2.48-4.494 2.597-4.559-1.429-2.09-3.623-2.324-4.39-2.376-2-.156-3.675 1.09-4.61 1.09zM15.53 3.83c.843-1.012 1.4-2.427 1.245-3.83-1.207.052-2.662.805-3.532 1.818-.78.896-1.454 2.338-1.273 3.714 1.338.104 2.715-.688 3.559-1.701',
		),
		'meta' => array(
			'color' => '#0866FF',
			'path'  => 'M6.915 4.03c-1.968 0-3.683 1.28-4.871 3.113C.704 9.208 0 11.883 0 14.449c0 .706.07 1.369.21 1.973a6.624 6.624 0 0 0 .265.86 5.297 5.297 0 0 0 .371.761c.696 1.159 1.818 1.927 3.593 1.927 1.497 0 2.633-.671 3.965-2.444.76-1.012 1.144-1.626 2.663-4.32l.756-1.339.186-.325c.061.1.121.196.183.3l2.152 3.595c.724 1.21 1.665 2.556 2.47 3.314 1.046.987 1.992 1.22 3.06 1.22 1.075 0 1.876-.355 2.455-.843a3.743 3.743 0 0 0 .81-.973c.542-.939.861-2.127.861-3.745 0-2.72-.681-5.357-2.084-7.45-1.282-1.912-2.957-2.93-4.716-2.93-1.047 0-2.088.467-3.053 1.308-.652.57-1.257 1.29-1.82 2.05-.69-.875-1.335-1.547-1.958-2.056-1.182-.966-2.315-1.303-3.454-1.303zm10.16 2.053c1.147 0 2.188.758 2.992 1.999 1.132 1.748 1.647 4.195 1.647 6.4 0 1.548-.368 2.9-1.839 2.9-.58 0-1.027-.23-1.664-1.004-.496-.601-1.343-1.878-2.832-4.358l-.617-1.028a44.908 44.908 0 0 0-1.255-1.98c.07-.109.141-.224.211-.327 1.12-1.667 2.118-2.602 3.358-2.602zm-10.201.553c1.265 0 2.058.791 2.675 1.446.307.327.737.871 1.234 1.579l-1.02 1.566c-.757 1.163-1.882 3.017-2.837 4.338-1.191 1.649-1.81 1.817-2.486 1.817-.524 0-1.038-.237-1.383-.794-.263-.426-.464-1.13-.464-2.046 0-2.221.63-4.535 1.66-6.088.454-.687.964-1.226 1.533-1.533a2.264 2.264 0 0 1 1.088-.285z',
		),
		'openai' => array(
			'color' => '#10A37F',
			'path'  => 'M22.2819 9.8211a5.9847 5.9847 0 0 0-.5157-4.9108 6.0462 6.0462 0 0 0-6.5098-2.9A6.0651 6.0651 0 0 0 4.9807 4.1818a5.9847 5.9847 0 0 0-3.9977 2.9 6.0462 6.0462 0 0 0 .7427 7.0966 5.98 5.98 0 0 0 .511 4.9107 6.051 6.051 0 0 0 6.5146 2.9001A5.9847 5.9847 0 0 0 13.2599 24a6.0557 6.0557 0 0 0 5.7718-4.2058 5.9894 5.9894 0 0 0 3.9977-2.9001 6.0557 6.0557 0 0 0-.7475-7.0729zm-9.022 12.6081a4.4755 4.4755 0 0 1-2.8764-1.0408l.1419-.0804 4.7783-2.7582a.7948.7948 0 0 0 .3927-.6813v-6.7369l2.02 1.1686a.071.071 0 0 1 .038.052v5.5826a4.504 4.504 0 0 1-4.4945 4.4944zm-9.6607-4.1254a4.4708 4.4708 0 0 1-.5346-3.0137l.142.0852 4.783 2.7582a.7712.7712 0 0 0 .7806 0l5.8428-3.3685v2.3324a.0804.0804 0 0 1-.0332.0615L9.74 19.9502a4.4992 4.4992 0 0 1-6.1408-1.6464zM2.3408 7.8956a4.485 4.485 0 0 1 2.3655-1.9728V11.6a.7664.7664 0 0 0 .3879.6765l5.8144 3.3543-2.0201 1.1685a.0757.0757 0 0 1-.071 0l-4.8303-2.7865A4.504 4.504 0 0 1 2.3408 7.872zm16.5963 3.8558L13.1038 8.364 15.1192 7.2a.0757.0757 0 0 1 .071 0l4.8303 2.7913a4.4944 4.4944 0 0 1-.6765 8.1042v-5.6772a.79.79 0 0 0-.407-.667zm2.0107-3.0231l-.142-.0852-4.7735-2.7818a.7759.7759 0 0 0-.7854 0L9.409 9.2297V6.8974a.0662.0662 0 0 1 .0284-.0615l4.8303-2.7866a4.4992 4.4992 0 0 1 6.6802 4.66zM8.3065 12.863l-2.02-1.1638a.0804.0804 0 0 1-.038-.0567V6.0742a4.4992 4.4992 0 0 1 7.3757-3.4537l-.142.0805L8.704 5.459a.7948.7948 0 0 0-.3927.6813zm1.0976-2.3654l2.602-1.4998 2.6069 1.4998v2.9994l-2.5974 1.4997-2.6067-1.4997Z',
		),
		'claude' => array(
			'color' => '#D97757',
			'path'  => 'm4.7144 15.9555 4.7174-2.6471.079-.2307-.079-.1275h-.2307l-.7893-.0486-2.6956-.0729-2.3375-.0971-2.2646-.1214-.5707-.1215-.5343-.7042.0546-.3522.4797-.3218.686.0608 1.5179.1032 2.2767.1578 1.6514.0972 2.4468.255h.3886l.0546-.1579-.1336-.0971-.1032-.0972L6.973 9.8356l-2.55-1.6879-1.3356-.9714-.7225-.4918-.3643-.4614-.1578-1.0078.6557-.7225.8803.0607.2246.0607.8925.686 1.9064 1.4754 2.4893 1.8336.3643.3035.1457-.1032.0182-.0728-.164-.2733-1.3539-2.4467-1.445-2.4893-.6435-1.032-.17-.6194c-.0607-.255-.1032-.4674-.1032-.7285L6.287.1335 6.6997 0l.9957.1336.419.3642.6192 1.4147 1.0018 2.2282 1.5543 3.0296.4553.8985.2429.8318.091.255h.1579v-.1457l.1275-1.706.2368-2.0947.2307-2.6957.0789-.7589.3764-.9107.7468-.4918.5828.2793.4797.686-.0668.4433-.2853 1.8517-.5586 2.9021-.3643 1.9429h.2125l.2429-.2429.9835-1.3053 1.6514-2.0643.7286-.8196.85-.9046.5464-.4311h1.0321l.759 1.1293-.34 1.1657-1.0625 1.3478-.8804 1.1414-1.2628 1.7-.7893 1.36.0729.1093.1882-.0183 2.8535-.607 1.5421-.2794 1.8396-.3157.8318.3886.091.3946-.3278.8075-1.967.4857-2.3072.4614-3.4364.8136-.0425.0304.0486.0607 1.5482.1457.6618.0364h1.621l3.0175.2247.7892.522.4736.6376-.079.4857-1.2142.6193-1.6393-.3886-3.825-.9107-1.3113-.3279h-.1822v.1093l1.0929 1.0686 2.0035 1.8092 2.5075 2.3314.1275.5768-.3218.4554-.34-.0486-2.2039-1.6575-.85-.7468-1.9246-1.621h-.1275v.17l.4432.6496 2.3436 3.5214.1214 1.0807-.17.3521-.6071.2125-.6679-.1214-1.3721-1.9246L14.38 17.959l-1.1414-1.9428-.1397.079-.674 7.2552-.3156.3703-.7286.2793-.6071-.4614-.3218-.7468.3218-1.4753.3886-1.9246.3157-1.53.2853-1.9004.17-.6314-.0121-.0425-.1397.0182-1.4328 1.9672-2.1796 2.9446-1.7243 1.8456-.4128.164-.7164-.3704.0667-.6618.4008-.5889 2.386-3.0357 1.4389-1.882.929-1.0868-.0062-.1579h-.0546l-6.3385 4.1164-1.1293.1457-.4857-.4554.0608-.7467.2307-.2429 1.9064-1.3114Z',
		),
		'perplexity' => array(
			'color' => '#1FB8CD',
			'path'  => 'M22.3977 7.0896h-2.3106V.0676l-7.5094 6.3542V.1577h-1.1554v6.1966L4.4904 0v7.0896H1.6023v10.3976h2.8882V24l6.932-6.3591v6.2005h1.1554v-6.0469l6.9318 6.1807v-6.4879h2.8882V7.0896zm-3.4657-4.531v4.531h-5.355l5.355-4.531zm-13.2862.0676 4.8691 4.4634H5.6458V2.6262zM2.7576 16.332V8.245h7.8476l-6.1149 6.1147v1.9723H2.7576zm2.8882 5.0404v-3.8852h.0001v-2.6488l5.7763-5.7764v7.0111l-5.7764 5.2993zm12.7086.0248-5.7766-5.1509V9.0618l5.7766 5.7766v6.5588zm2.8882-5.0652h-1.733v-1.9723L13.3948 8.245h7.8478v8.087z',
		),
		'gemini' => array(
			'color' => '#8E75B2',
			'path'  => 'M11.04 19.32Q12 21.51 12 24q0-2.49.93-4.68.96-2.19 2.58-3.81t3.81-2.55Q21.51 12 24 12q-2.49 0-4.68-.93a12.3 12.3 0 0 1-3.81-2.58 12.3 12.3 0 0 1-2.58-3.81Q12 2.49 12 0q0 2.49-.96 4.68-.93 2.19-2.55 3.81a12.3 12.3 0 0 1-3.81 2.58Q2.49 12 0 12q2.49 0 4.68.96 2.19.93 3.81 2.55t2.55 3.81',
		),
		);
	}

	/**
	 * The kinds: label, group, the brand mark or the plugin's own icon, the words that give it away in a User-Agent and the host endings
	 * of the crawler's real addresses (empty: the owner does not publish a way to check).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function kinds(): array {
		return array(
			'adsbot'     => array( __( 'Google Ads bot', 'baza-helper' ), 'google', 'googleads', '', array( 'AdsBot-Google-Mobile', 'AdsBot-Google', 'Mediapartners-Google', 'APIs-Google' ), array( '.googlebot.com', '.google.com' ) ),
			'googlebot'  => array( __( 'Googlebot', 'baza-helper' ), 'google', 'google', '', array( 'Googlebot-Image', 'Googlebot-News', 'Googlebot-Video', 'Googlebot', 'Google-InspectionTool', 'Storebot-Google', 'GoogleOther', 'Google-Read-Aloud', 'Google-Site-Verification' ), array( '.googlebot.com', '.google.com', '.googleusercontent' . '.com' ) ),
			'bing'       => array( __( 'Bing', 'baza-helper' ), 'search', '', 'sitemap', array( 'bingbot', 'BingPreview', 'msnbot', 'adidxbot' ), array( '.search.msn.com' ) ),
			'yandex'     => array( __( 'Yandex', 'baza-helper' ), 'search', '', 'sitemap', array( 'YandexBot', 'YandexImages', 'YandexMobileBot', 'YandexMetrika', 'YandexAccessibilityBot' ), array( '.yandex.ru', '.yandex.net', '.yandex.com' ) ),
			'baidu'      => array( __( 'Baidu', 'baza-helper' ), 'search', 'baidu', '', array( 'Baiduspider' ), array( '.baidu.com', '.baidu.jp' ) ),
			'duckduckgo' => array( __( 'DuckDuckGo', 'baza-helper' ), 'search', 'duckduckgo', '', array( 'DuckDuckBot', 'DuckAssistBot' ), array() ),
			'apple'      => array( __( 'Applebot', 'baza-helper' ), 'search', 'apple', '', array( 'Applebot' ), array( '.applebot.apple.com' ) ),
			'meta'       => array( __( 'Facebook and Instagram', 'baza-helper' ), 'social', 'meta', '', array( 'facebookexternalhit', 'meta-externalagent', 'Facebot', 'FacebookBot' ), array() ),
			'openai'     => array( __( 'ChatGPT and OpenAI', 'baza-helper' ), 'ai', 'openai', '', array( 'GPTBot', 'ChatGPT-User', 'OAI-SearchBot' ), array() ),
			'claude'     => array( __( 'Claude and Anthropic', 'baza-helper' ), 'ai', 'claude', '', array( 'ClaudeBot', 'Claude-User', 'Claude-SearchBot', 'Claude-Web', 'anthropic-ai' ), array() ),
			'perplexity' => array( __( 'Perplexity', 'baza-helper' ), 'ai', 'perplexity', '', array( 'PerplexityBot', 'Perplexity-User' ), array() ),
			'aibot'      => array( __( 'Other AI crawler', 'baza-helper' ), 'ai', '', 'magic', array( 'CCBot', 'Bytespider', 'Amazonbot', 'cohere-ai', 'Diffbot', 'ImagesiftBot', 'Omgilibot', 'PetalBot', 'MistralAI-User' ), array() ),
			'seo'        => array( __( 'SEO service', 'baza-helper' ), 'seo', '', 'chart', array( 'AhrefsBot', 'SemrushBot', 'MJ12bot', 'DotBot', 'Screaming Frog', 'Sitebulb', 'rogerbot', 'BLEXBot', 'DataForSeoBot', 'serpstatbot', 'SeznamBot' ), array() ),
			'monitor'    => array( __( 'Uptime and speed check', 'baza-helper' ), 'other', '', 'activity', array( 'UptimeRobot', 'Pingdom', 'StatusCake', 'Site24x7', 'BetterUptime', 'GTmetrix', 'Chrome-Lighthouse', 'PTST', 'Datadog' ), array() ),
			'probe'      => array( __( 'Scanner or probe', 'baza-helper' ), 'probe', '', 'warning', array( 'sqlmap', 'nikto', 'nmap', 'masscan', 'zgrab', 'nuclei', 'wpscan', 'dirbuster', 'gobuster', 'acunetix', 'netsparker', 'openvas', 'havij' ), array() ),
			'bot'        => array( __( 'Other bot or script', 'baza-helper' ), 'other', '', 'sitemap', array(), array() ),
			'browser'    => array( __( 'Visitor with a browser', 'baza-helper' ), 'visitor', '', 'user', array(), array() ),
			'unknown'    => array( __( 'No User-Agent', 'baza-helper' ), 'other', '', 'eye', array(), array() ),
		);
	}

	/** @return array<string,string> The groups of the filter. */
	public static function groups(): array {
		return array(
			'google'  => __( 'Google (Ads and search)', 'baza-helper' ),
			'search'  => __( 'Other search engines', 'baza-helper' ),
			'ai'      => __( 'AI crawlers', 'baza-helper' ),
			'seo'     => __( 'SEO services', 'baza-helper' ),
			'probe'   => __( 'Scanners and probes', 'baza-helper' ),
			'visitor' => __( 'Visitors', 'baza-helper' ),
			'other'   => __( 'Other', 'baza-helper' ),
		);
	}

	/** The kinds of one group of the filter (social sites count as "other"). @return string[] */
	public static function keys_of( string $group ): array {
		$keys = array();

		foreach ( self::kinds() as $key => $kind ) {
			if ( $kind[1] === $group || ( 'other' === $group && 'social' === $kind[1] ) ) {
				$keys[] = $key;
			}
		}

		return $keys;
	}

	/** What a request for this address is, apart from who asks: the places leaks and logins are looked for. */
	public static function probe_path( string $url ): bool {
		return (bool) preg_match( '~(?:^|/)\.(?:env|git|svn|aws|ssh|htaccess|htpasswd|DS_Store)|wp-config|xmlrpc\.php|phpmyadmin|/pma/|adminer|eval-stdin|/vendor/phpunit|cgi-bin|/shell|backup\.(?:zip|sql|tar|gz)|dump\.sql|wp-login\.php\.|\.(?:bak|old|orig|swp|save)$|id_rsa|/actuator|/\.well-known/security\.txt\.php|wp-content/plugins/[^/]+/(?:readme|changelog)\.txt~i', $url );
	}

	/**
	 * Who this is. A named crawler is recognised first; then a request for a leak or a login place makes it a probe whatever it calls itself;
	 * then any bot-like word; then a browser.
	 *
	 * @return array{key:string,name:string} The kind and the word of the User-Agent that gave it away.
	 */
	public static function identify( string $ua, string $url = '' ): array {
		$ua = trim( $ua );

		if ( '' === $ua ) {
			return array( 'key' => self::probe_path( $url ) ? 'probe' : 'unknown', 'name' => '' );
		}

		foreach ( self::kinds() as $key => $kind ) {
			foreach ( $kind[4] as $word ) {
				if ( false !== stripos( $ua, $word ) ) {
					return array( 'key' => $key, 'name' => $word );
				}
			}
		}

		if ( self::probe_path( $url ) ) {
			return array( 'key' => 'probe', 'name' => '' );
		}

		if ( preg_match( '~(bot|crawl|spider|slurp|scrap|fetch|python-requests|python-urllib|curl/|wget|java/|go-http-client|okhttp|libwww|axios|node-fetch|httpclient|headless)~i', $ua, $m ) ) {
			return array( 'key' => 'bot', 'name' => $m[1] );
		}

		return array( 'key' => 'browser', 'name' => '' );
	}

	/** Whether the kind has a way to check that the visitor is the crawler it says. */
	public static function checkable( string $key ): bool {
		return ! empty( self::kinds()[ $key ][5] );
	}

	/**
	 * Is this address really that crawler? The reverse lookup of the address names a host of the owner, and that host's address is this one
	 * again (the way Google and Bing describe it). The answer is kept for a day. Null when the lookup could not be made.
	 */
	public static function verify( string $key, string $ip ): ?bool {
		$hosts = (array) ( self::kinds()[ $key ][5] ?? array() );

		if ( ! $hosts || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return null;
		}

		$cache = 'baza_helper_rd_bot_' . md5( $key . '|' . $ip );
		$known = get_transient( $cache );

		if ( false !== $known ) {
			return '' === $known ? null : '1' === $known;
		}

		$name = gethostbyaddr( $ip );

		if ( ! is_string( $name ) || $name === $ip ) {
			set_transient( $cache, '', HOUR_IN_SECONDS );

			return null;
		}

		$ok = false;

		foreach ( $hosts as $suffix ) {
			if ( substr( strtolower( $name ), -strlen( $suffix ) ) === $suffix ) {
				$ok = true;
				break;
			}
		}

		if ( $ok ) {
			$back = (array) gethostbynamel( $name );
			$ok   = in_array( $ip, $back, true );
		}

		set_transient( $cache, $ok ? '1' : '0', DAY_IN_SECONDS );

		return $ok;
	}

	/** The address with the last part cut off: 203.0.113.0 and 2001:db8:1234::, enough to tell networks apart and not a person. */
	public static function anonymise( string $ip ): string {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return (string) preg_replace( '/\.\d+$/', '.0', $ip );
		}

		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = (string) inet_pton( $ip );

			return (string) inet_ntop( substr( $packed, 0, 6 ) . str_repeat( "\0", 10 ) );
		}

		return '';
	}

	/** The label of a kind. */
	public static function label( string $key ): string {
		return (string) ( self::kinds()[ $key ][0] ?? '' );
	}

	/**
	 * The mark of a kind: a brand mark in its colour, or one icon of the plugin's own set. Trusted markup (the paths and names are fixed here).
	 *
	 * @param string $key Kind.
	 */
	public static function icon( string $key ): string {
		$kind = self::kinds()[ $key ] ?? null;

		if ( ! $kind ) {
			return '';
		}

		$marks = self::marks();

		if ( '' !== $kind[2] && isset( $marks[ $kind[2] ] ) ) {
			$mark = $marks[ $kind[2] ];

			return '<span class="baza-helper-rd-who__logo" style="--baza-helper-rd-brand:' . esc_attr( $mark['color'] ) . '" aria-hidden="true"><svg viewBox="0 0 24 24" width="14" height="14" fill="currentColor"><path d="' . esc_attr( $mark['path'] ) . '"/></svg></span>';
		}

		return '<span class="baza-helper-rd-who__logo is-plain" aria-hidden="true">' . ( function_exists( 'baza_helper_ui_icon' ) ? baza_helper_ui_icon( (string) $kind[3], 14 ) : '' ) . '</span>';
	}

	/**
	 * The cell "who": the mark, the name of the kind (and the User-Agent word when it adds something), and a note when the claim was checked.
	 *
	 * @param string    $key      Kind.
	 * @param string    $name     The User-Agent word.
	 * @param int|null  $verified 1 yes, 0 no (somebody pretends), null not checked.
	 */
	public static function badge( string $key, string $name = '', ?int $verified = null ): string {
		if ( '' === $key ) {
			return '<span class="baza-helper-rd-who is-old">' . esc_html__( 'Not recorded', 'baza-helper' ) . '</span>';
		}

		$label = self::label( $key );
		// The word of the User-Agent that gave it away (AdsBot-Google-Mobile, SemrushBot...) when it says more than the name of the kind.
		$extra = '' !== $name && 0 !== strcasecmp( $name, $label ) ? ' <small>' . esc_html( $name ) . '</small>' : '';
		$note  = '';

		if ( 1 === $verified ) {
			$note = ' <em class="is-ok" title="' . esc_attr__( 'The address belongs to this crawler (checked by reverse DNS).', 'baza-helper' ) . '">' . esc_html__( 'verified', 'baza-helper' ) . '</em>';
		} elseif ( 0 === $verified ) {
			$note = ' <em class="is-fake" title="' . esc_attr__( 'The visitor says it is this crawler, but its address is not one of the owner\'s. Somebody pretends.', 'baza-helper' ) . '">' . esc_html__( 'not genuine', 'baza-helper' ) . '</em>';
		}

		return '<span class="baza-helper-rd-who' . ( in_array( $key, self::CRITICAL, true ) ? ' is-critical' : '' ) . '">' . self::icon( $key ) . '<span>' . esc_html( $label ) . $extra . $note . '</span></span>';
	}
}
