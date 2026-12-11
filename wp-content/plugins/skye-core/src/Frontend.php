<?php
declare(strict_types=1);

namespace Skye;

/**
 * Front-end glue for the Bricks templates: the shortcodes that place the server-rendered pieces
 * ([skye_place part="…"], [skye_header], [skye_footer]) and the language/market of the current view.
 */
final class Frontend {

	public static function register(): void {
		add_shortcode( 'skye_place', [ self::class, 'place_shortcode' ] );
		add_shortcode( 'skye_tour', [ self::class, 'tour_shortcode' ] );
		add_shortcode( 'skye_tours', [ self::class, 'tours_shortcode' ] );
		add_shortcode( 'skye_route', [ self::class, 'route_shortcode' ] );
		add_shortcode( 'skye_routes', [ self::class, 'routes_shortcode' ] );
		add_shortcode( 'skye_places', [ self::class, 'places_shortcode' ] );
		add_shortcode( 'skye_home', [ self::class, 'home_shortcode' ] );
		add_shortcode( 'skye_motorhome', [ self::class, 'motorhome_shortcode' ] );
		add_shortcode( 'skye_experiences', [ self::class, 'experiences_shortcode' ] );
		add_shortcode( 'skye_guide', [ self::class, 'guide_shortcode' ] );
		add_shortcode( 'skye_guides', [ self::class, 'guides_shortcode' ] );
		add_shortcode( 'skye_header', [ self::class, 'header_shortcode' ] );
		add_shortcode( 'skye_footer', [ self::class, 'footer_shortcode' ] );
		add_action( 'wp_footer', [ self::class, 'assistant' ] );
		add_filter( 'wp_robots', [ self::class, 'robots' ] );
		add_filter( 'document_title_parts', [ self::class, 'title_parts' ] );
		add_action( 'wp_head', [ self::class, 'open_graph' ], 1 );
		add_action( 'after_setup_theme', static fn() => register_nav_menus( [ 'skye_primary' => __( 'Skye primary navigation', 'skye-core' ), 'skye_legal' => __( 'Skye legal links (footer)', 'skye-core' ) ] ) );
	}

	/** @return array{lang:string, market:string} Language from WPML when present; market from the language (§9). */
	public static function context(): array {
		$lang = (string) apply_filters( 'wpml_current_language', null );
		if ( '' === $lang ) {
			$lang = substr( get_locale(), 0, 2 );
		}
		$lang = strtolower( $lang );
		return [ 'lang' => $lang, 'market' => (string) apply_filters( 'skye_market', Units::market_for_lang( $lang ), $lang ) ];
	}

	/** Archive URL of a content type, or null when it has none. */
	private static function archive( string $post_type ): ?string {
		$url = get_post_type_archive_link( $post_type );
		return $url ? (string) $url : null;
	}

	/**
	 * [skye_place part="facts"]: one block of the current Place (or of `id`). Parts: see Render\PlaceBlocks::PARTS.
	 *
	 * @param array<string, string>|string $atts
	 */
	public static function place_shortcode( $atts ): string {
		$atts = shortcode_atts( [ 'part' => 'facts', 'id' => '' ], is_array( $atts ) ? $atts : [], 'skye_place' );
		$post = get_post( '' !== $atts['id'] ? (int) $atts['id'] : get_the_ID() );
		if ( ! $post || PostTypes::PLACE !== $post->post_type || ! in_array( $atts['part'], Render\PlaceBlocks::PARTS, true ) ) {
			return '';
		}
		[ 'lang' => $lang, 'market' => $market ] = self::context();

		static $items = [];
		$key = $post->ID . '|' . $lang . '|' . $market;
		if ( ! isset( $items[ $key ] ) ) {
			$items[ $key ] = self::with_markup( Api\Places::item( $post, $lang, $market ) );
		}
		return Render\PlaceBlocks::render( $atts['part'], $items[ $key ], $market );
	}

	/** Adds what only the page needs: site links, and responsive <img> markup for every photo shown. */
	private static function with_markup( array $item ): array {
		$item['_links'] = [ 'home' => home_url( '/' ), 'places' => self::archive( PostTypes::PLACE ), 'tours' => self::archive( PostTypes::TOUR ), 'zone' => ! empty( $item['zone']['slug'] ) ? self::zone_url( (string) $item['zone']['slug'] ) : null ];

		$img = static function ( ?array $image, string $sizes, bool $eager = false ): ?array {
			if ( $image && ! empty( $image['id'] ) ) {
				$image['html'] = wp_get_attachment_image( (int) $image['id'], 'large', false, [ 'sizes' => $sizes, 'loading' => $eager ? 'eager' : 'lazy', 'fetchpriority' => $eager ? 'high' : 'auto', 'decoding' => 'async' ] );
			}
			return $image;
		};
		$single        = empty( $item['gallery'] );
		$item['image'] = $img( $item['image'] ?? null, $single ? '(min-width: 1264px) 1200px, 100vw' : '(min-width: 1264px) 800px, 100vw', true );
		foreach ( $item['gallery'] ?? [] as $i => $g ) {
			$item['gallery'][ $i ] = $img( $g, '(min-width: 1264px) 400px, 50vw' );
		}
		foreach ( $item['nearby_places'] ?? [] as $i => $n ) {
			$item['nearby_places'][ $i ]['image'] = $img( Api\PlaceSerializer::image_by_id( Lang::thumbnail_id( (int) $n['id'] ) ), '(min-width: 800px) 260px, 60vw' );
		}
		return $item;
	}

	/** Responsive <img> markup (srcset) for an API image object. */
	private static function picture( ?array $image, string $sizes, bool $eager = false ): ?array {
		if ( $image && ! empty( $image['id'] ) ) {
			$image['html'] = wp_get_attachment_image( (int) $image['id'], 'large', false, [ 'sizes' => $sizes, 'loading' => $eager ? 'eager' : 'lazy', 'fetchpriority' => $eager ? 'high' : 'auto', 'decoding' => 'async' ] );
		}
		return $image;
	}

	/** A tour's API object for this page view, with site links, stop links and image markup. */
	private static function tour_item( \WP_Post $post, string $market, bool $full ): array {
		$item           = Api\Collection::item( $post, $market, $full );
		$item['_links'] = [ 'home' => home_url( '/' ), 'tours' => self::archive( PostTypes::TOUR ) ];
		// Bókun's firewall answers 403 to a calendar embedded from a loopback address.
		$item['_loopback'] = in_array( (string) wp_parse_url( home_url(), PHP_URL_HOST ), [ 'localhost', '127.0.0.1', '[::1]' ], true );
		// Our own checkout replaces the link out and Bókun's widget wherever it is configured and the tour has a product.
		if ( Api\Checkout::enabled() && ! empty( $item['offer']['bokun_product_id'] ) ) {
			$sandbox           = 'sandbox' === Revolut\Client::environment();
			$item['_checkout'] = [
				'api'    => untrailingslashit( rest_url( 'skye/v1/checkout' ) ),
				'tour'   => $post->ID,
				'lang'   => self::context()['lang'],
				'locale' => str_replace( '_', '-', (string) get_locale() ),
				'mode'   => $sandbox ? 'sandbox' : 'prod',
				'embed'  => ( $sandbox ? Revolut\Client::SANDBOX : Revolut\Client::PRODUCTION ) . '/embed.js',
				// The public key is meant for the browser: it draws the Apple Pay, Google Pay and Revolut Pay buttons.
				'public' => Config::get( 'REVOLUT_PUBLIC_KEY' ),
				'max'    => Checkout\Service::MAX_PEOPLE,
			];
		}
		$several        = $full && ! empty( $item['gallery'] );
		$item['image']  = self::picture( $item['image'] ?? null, $full ? ( $several ? '(min-width: 1264px) 800px, 100vw' : '(min-width: 1264px) 1200px, 100vw' ) : '(min-width: 800px) 600px, 100vw', $full );
		foreach ( $item['gallery'] ?? [] as $i => $g ) {
			$item['gallery'][ $i ] = self::picture( $g, '(min-width: 1264px) 400px, 50vw' );
		}
		foreach ( $item['days'] ?? [] as $d => $day ) {
			foreach ( $day['stops'] ?? [] as $i => $stop ) {
				if ( ! empty( $stop['place']['id'] ) ) {
					$id = (int) $stop['place']['id'];
					$item['days'][ $d ]['stops'][ $i ]['place']['url'] = get_permalink( $id );
					// Each stop shows the cover of its place: a photo is uploaded once and appears everywhere.
					$item['days'][ $d ]['stops'][ $i ]['place']['image'] = self::picture( Api\PlaceSerializer::image_by_id( Lang::thumbnail_id( $id ) ), '120px' );
				}
			}
		}
		return $item;
	}

	/** The tour as its page shows it, built once per request: the blocks and the JSON-LD read the same data. */
	public static function tour_view( \WP_Post $post ): array {
		static $items = [];
		[ 'market' => $market ] = self::context();
		$key = $post->ID . '|' . $market;
		$items[ $key ] ??= self::tour_item( $post, $market, true );
		return $items[ $key ];
	}

	/**
	 * The trip assistant: a button on every page that opens a conversation. Printed only when a key
	 * is configured. It is an addition: everything it says comes from pages a visitor can read without it.
	 */
	public static function assistant(): void {
		if ( is_admin() || ! Api\Bot::enabled() ) {
			return;
		}
		[ 'lang' => $lang ] = self::context();
		$post               = is_singular( Bot\Service::TYPES ) ? get_queried_object() : null;
		$config             = [
			'api'     => untrailingslashit( rest_url( 'skye/v1/bot' ) ),
			'lang'    => $lang,
			'page'    => $post instanceof \WP_Post ? [ 'type' => $post->post_type, 'slug' => Lang::slug( $post ) ] : null,
			'strings' => Render\Chrome::assistant_strings(),
		];
		echo Render\Chrome::assistant( $config ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the renderer.
		wp_enqueue_script( 'skye-bot', plugins_url( 'assets/bot.js', SKYE_CORE_DIR . '/skye-core.php' ), [], SKYE_CORE_VERSION . '-' . (string) @filemtime( SKYE_CORE_DIR . '/assets/bot.js' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/** The checkout script, loaded only on a page that shows the booking block. */
	private static function enqueue_checkout(): void {
		wp_enqueue_script( 'skye-checkout', plugins_url( 'assets/checkout.js', SKYE_CORE_DIR . '/skye-core.php' ), [], SKYE_CORE_VERSION . '-' . (string) @filemtime( SKYE_CORE_DIR . '/assets/checkout.js' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * [skye_tour part="offer"]: one block of the current Tour (or of `id`). Parts: see Render\TourBlocks::PARTS.
	 *
	 * @param array<string, string>|string $atts
	 */
	public static function tour_shortcode( $atts ): string {
		$atts = shortcode_atts( [ 'part' => 'offer', 'id' => '' ], is_array( $atts ) ? $atts : [], 'skye_tour' );
		$post = get_post( '' !== $atts['id'] ? (int) $atts['id'] : get_the_ID() );
		if ( ! $post || PostTypes::TOUR !== $post->post_type || ! in_array( $atts['part'], Render\TourBlocks::PARTS, true ) ) {
			return '';
		}
		[ 'market' => $market ] = self::context();
		$view                   = self::tour_view( $post );
		if ( 'booking' === $atts['part'] && ! empty( $view['_checkout'] ) ) {
			self::enqueue_checkout();
		}
		return Render\TourBlocks::render( $atts['part'], $view, $market );
	}

	/** [skye_tours]: the tours listing (intro and one comparison card per published tour). */
	public static function tours_shortcode(): string {
		[ 'market' => $market ] = self::context();
		$tours = [];
		foreach ( get_posts( [ 'post_type' => PostTypes::TOUR, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 20, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
			$tours[] = self::tour_item( $post, $market, false );
		}
		return Render\TourBlocks::listing( $tours, $market );
	}

	/** A route's API object for this page view: site links, stop links and photos, and its equivalent tour. */
	private static function route_item( \WP_Post $post, string $market, bool $full ): array {
		$item           = Api\Collection::item( $post, $market, $full );
		$item['_links'] = [ 'home' => home_url( '/' ), 'routes' => self::archive( PostTypes::ROUTE ) ];
		$item['image']  = self::picture( $item['image'] ?? null, $full ? '(min-width: 1264px) 1200px, 100vw' : '(min-width: 800px) 600px, 100vw', $full );
		if ( ! $full ) {
			return $item;
		}
		foreach ( $item['days'] ?? [] as $d => $day ) {
			foreach ( $day['stops'] ?? [] as $i => $stop ) {
				if ( empty( $stop['place']['id'] ) ) {
					continue;
				}
				$id = (int) $stop['place']['id'];
				$item['days'][ $d ]['stops'][ $i ]['place']['url']   = get_permalink( $id );
				$item['days'][ $d ]['stops'][ $i ]['place']['image'] = self::picture( Api\PlaceSerializer::image_by_id( Lang::thumbnail_id( $id ) ), '(min-width: 768px) 160px, 96px' );
			}
			if ( ! empty( $day['night_lodging']['id'] ) ) {
				$item['days'][ $d ]['night_lodging']['url'] = get_permalink( (int) $day['night_lodging']['id'] );
			}
		}
		$tour = ! empty( $item['equivalent_tour']['id'] ) ? get_post( (int) $item['equivalent_tour']['id'] ) : null;
		if ( $tour && 'publish' === $tour->post_status ) {
			$item['_tour'] = self::tour_item( $tour, $market, false );
		}
		return $item;
	}

	/**
	 * [skye_route part="itinerary"]: one block of the current Route (or of `id`). Parts: see Render\RouteBlocks::PARTS.
	 *
	 * @param array<string, string>|string $atts
	 */
	public static function route_shortcode( $atts ): string {
		$atts = shortcode_atts( [ 'part' => 'itinerary', 'id' => '' ], is_array( $atts ) ? $atts : [], 'skye_route' );
		$post = get_post( '' !== $atts['id'] ? (int) $atts['id'] : get_the_ID() );
		if ( ! $post || PostTypes::ROUTE !== $post->post_type || ! in_array( $atts['part'], Render\RouteBlocks::PARTS, true ) ) {
			return '';
		}
		[ 'market' => $market ] = self::context();
		static $items = [];
		$key = $post->ID . '|' . $market;
		$items[ $key ] ??= self::route_item( $post, $market, true );
		return Render\RouteBlocks::render( $atts['part'], $items[ $key ], $market );
	}

	/**
	 * The car and motorhome page: every spot of the language being viewed with the name of its
	 * area, and the routes marked as suitable for a motorhome. Built once per request.
	 */
	public static function motorhome_view(): array {
		static $view = null;
		if ( null !== $view ) {
			return $view;
		}
		[ 'market' => $market ] = self::context();
		$spots = [];
		foreach ( get_posts( [ 'post_type' => PostTypes::MOTORHOME, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 200, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
			$item  = Api\Collection::item( $post, $market, true );
			$terms = get_the_terms( $post, Taxonomies::ZONE );
			$item['zone_name'] = is_array( $terms ) && $terms ? Text::plain( $terms[0]->name ) : '';
			$spots[]           = $item;
		}
		$routes = [];
		foreach ( get_posts( [ 'post_type' => PostTypes::ROUTE, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
			$item = Api\Collection::item( $post, $market, false );
			if ( ! empty( $item['motorhome_ok'] ) ) {
				$routes[] = $item;
			}
		}
		$view = [
			'links'  => [ 'home' => home_url( '/' ), 'routes' => self::archive( PostTypes::ROUTE ) ],
			'spots'  => $spots,
			'routes' => $routes,
		];
		return $view;
	}

	/** A guide as the page and the structured data need it: the full item, its excerpt and the links around it. */
	public static function guide_view( \WP_Post $post ): array {
		static $items = [];
		[ 'market' => $market ] = self::context();
		if ( ! isset( $items[ $post->ID ] ) ) {
			$item             = Api\Collection::item( $post, $market, true );
			if ( empty( $item['summary'] ) ) {
				$item['summary'] = Text::plain( $post->post_excerpt );
			}
			$item['_links']   = [ 'home' => home_url( '/' ), 'guides' => self::archive( PostTypes::GUIDE ) ];
			$items[ $post->ID ] = $item;
		}
		return $items[ $post->ID ];
	}

	/** [skye_guide]: the page of the current guide. */
	public static function guide_shortcode(): string {
		$post = get_post( get_the_ID() );
		return $post && PostTypes::GUIDE === $post->post_type ? Render\GuideBlocks::page( self::guide_view( $post ) ) : '';
	}

	/** [skye_guides]: the practical information listing, in the order set on each guide. */
	public static function guides_shortcode(): string {
		$guides = array_map( [ self::class, 'guide_view' ], get_posts( [ 'post_type' => PostTypes::GUIDE, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 100 ] ) );
		usort( $guides, static fn( array $a, array $b ) => [ (float) ( $a['sort_order'] ?? 0 ), (string) $a['title'] ] <=> [ (float) ( $b['sort_order'] ?? 0 ), (string) $b['title'] ] );
		return Render\GuideBlocks::listing( [ 'guides' => $guides, 'links' => [ 'home' => home_url( '/' ) ] ] );
	}

	/** [skye_experiences]: every activity of the language being viewed, with its area and where it leaves from. */
	public static function experiences_shortcode(): string {
		[ 'market' => $market ] = self::context();
		$items = [];
		foreach ( get_posts( [ 'post_type' => PostTypes::EXPERIENCE, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 300, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
			$item              = Api\Collection::item( $post, $market, true );
			$terms             = get_the_terms( $post, Taxonomies::ZONE );
			$item['zone_name'] = is_array( $terms ) && $terms ? Text::plain( $terms[0]->name ) : '';
			$item['text']      = (string) apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
			$from              = Meta::ids( $post->ID, 'departure_place' );
			$place             = $from ? get_post( $from[0] ) : null;
			$item['departure'] = $place && 'publish' === $place->post_status ? [ 'title' => Text::title( $place ), 'url' => (string) get_permalink( $place ) ] : null;
			$items[]           = $item;
		}
		return Render\Experiences::page( [ 'experiences' => $items, 'links' => [ 'home' => home_url( '/' ) ] ], $market );
	}

	/** [skye_motorhome]: the car and motorhome page. */
	public static function motorhome_shortcode(): string {
		[ 'market' => $market ] = self::context();
		return Render\Motorhome::page( self::motorhome_view(), $market );
	}

	/** [skye_routes]: the routes listing. */
	public static function routes_shortcode(): string {
		[ 'market' => $market ] = self::context();
		$routes = [];
		foreach ( get_posts( [ 'post_type' => PostTypes::ROUTE, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
			$routes[] = self::route_item( $post, $market, false );
		}
		return Render\RouteBlocks::listing( $routes, $market );
	}

	/** URL of a zone page, or null when the zone does not exist. */
	private static function zone_url( string $slug ): ?string {
		$id  = Lang::term_id( Taxonomies::ZONE, $slug );
		$url = $id ? get_term_link( $id, Taxonomies::ZONE ) : null;
		return is_string( $url ) ? $url : null;
	}

	/** Is this the places directory or one of the zone pages? */
	public static function is_directory(): bool {
		return is_post_type_archive( PostTypes::PLACE ) || is_tax( Taxonomies::ZONE );
	}

	/** The category/profile filters of the current request, as slugs ('' when not set). */
	private static function requested_filters(): array {
		$out = [];
		foreach ( [ 'category', 'profile' ] as $k ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter of a public listing.
			$out[ $k ] = isset( $_GET[ $k ] ) && is_string( $_GET[ $k ] ) ? sanitize_title( wp_unslash( $_GET[ $k ] ) ) : '';
		}
		return $out;
	}

	/** Every published place of the language being viewed, as a summary with its photo. Built once per request. */
	private static function all_places(): array {
		static $places = null;
		if ( null === $places ) {
			[ 'lang' => $lang, 'market' => $market ] = self::context();
			$places = [];
			foreach ( get_posts( [ 'post_type' => PostTypes::PLACE, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 500, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
				$p          = Api\PlaceSerializer::summary( $post, $lang, $market );
				$p['image'] = self::picture( $p['image'] ?? null, '(min-width: 1100px) 380px, (min-width: 700px) 50vw, 100vw' );
				$places[]   = $p;
			}
		}
		return $places;
	}

	/** Slugs of the places shown on the home page, in order. Change the list with the `skye_home_places` filter. */
	public const HOME_PLACES = [ 'old-man-of-storr', 'quiraing', 'fairy-pools', 'neist-point', 'dunvegan-castle', 'eilean-donan-castle' ];

	/** What the home page shows, all of it taken from content that exists: tours, routes, zones, places. */
	public static function home_view(): array {
		[ 'market' => $market ] = self::context();
		$places = self::all_places();
		$order  = Taxonomies::terms();
		$base   = (string) self::archive( PostTypes::PLACE );
		$none   = [ 'zone' => '', 'category' => '', 'profile' => '' ];

		$tours = [];
		foreach ( get_posts( [ 'post_type' => PostTypes::TOUR, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 20, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
			$tours[] = self::tour_item( $post, $market, false );
		}
		usort( $tours, static fn( $a, $b ) => (int) ( $a['days_count'] ?? 0 ) <=> (int) ( $b['days_count'] ?? 0 ) ); // shortest first
		$routes = [];
		foreach ( get_posts( [ 'post_type' => PostTypes::ROUTE, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 50, 'orderby' => 'title', 'order' => 'ASC' ] ) as $post ) {
			$routes[] = self::route_item( $post, $market, false );
		}

		$zones = [];
		foreach ( Directory::options( $places, $none, 'zone', $order[ Taxonomies::ZONE ] ) as $z ) {
			$id      = Lang::term_id( Taxonomies::ZONE, $z['slug'] );
			$term    = $id ? get_term( $id, Taxonomies::ZONE ) : null;
			$url     = self::zone_url( $z['slug'] );
			$zones[] = [ 'name' => $z['name'], 'count' => $z['count'], 'url' => $url ?? $base, 'intro' => $term instanceof \WP_Term ? trim( wp_strip_all_tags( $term->description ) ) : '' ];
		}
		$profiles = [];
		foreach ( Directory::options( $places, $none, 'profile', $order[ Taxonomies::PROFILE ] ) as $p ) {
			$profiles[] = [ 'name' => $p['name'], 'count' => $p['count'], 'url' => (string) add_query_arg( 'profile', $p['slug'], $base ) ];
		}

		$by_slug  = array_column( $places, null, 'slug' );
		$featured = [];
		foreach ( (array) apply_filters( 'skye_home_places', self::HOME_PLACES ) as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				$featured[] = $by_slug[ $slug ];
			}
		}
		$hero = null;
		foreach ( array_merge( $featured, $tours ) as $item ) {
			if ( ! empty( $item['image']['id'] ) ) {
				$hero = self::picture( Api\PlaceSerializer::image_by_id( (int) $item['image']['id'] ), '(min-width: 992px) 560px, 100vw', true );
				break;
			}
		}
		// The routes card shows a route's own photo, or else a second featured place: never an empty frame.
		$own = null;
		foreach ( array_merge( $routes, array_slice( $featured, 1 ) ) as $item ) {
			if ( ! empty( $item['image']['id'] ) && ( ! $hero || (int) $item['image']['id'] !== (int) $hero['id'] ) ) {
				$own = self::picture( Api\PlaceSerializer::image_by_id( (int) $item['image']['id'] ), '(min-width: 768px) 600px, 100vw' );
				break;
			}
		}
		return [
			'links'      => [ 'tours' => self::archive( PostTypes::TOUR ), 'places' => self::archive( PostTypes::PLACE ), 'routes' => self::archive( PostTypes::ROUTE ), 'motorhome' => self::archive( PostTypes::MOTORHOME ) ],
			'hero_image' => $hero,
			'own_image'  => $own,
			'tours'      => $tours,
			'routes'     => $routes,
			'zones'      => $zones,
			'profiles'   => $profiles,
			'places'     => $featured,
		];
	}

	/** [skye_home]: the home page. */
	public static function home_shortcode(): string {
		[ 'market' => $market ] = self::context();
		return Render\Home::page( self::home_view(), $market );
	}

	/**
	 * Everything the directory (or a zone page) shows: places, groups, filters with their URLs.
	 * The zone is part of the path (/zone/trotternish/); category and profile are query parameters.
	 * Built once per request: the page and its JSON-LD read the same data.
	 */
	public static function places_view(): array {
		static $view = null;
		if ( null !== $view ) {
			return $view;
		}
		[ 'lang' => $lang, 'market' => $market ] = self::context();

		$term   = is_tax( Taxonomies::ZONE ) ? get_queried_object() : null;
		$zone   = $term instanceof \WP_Term ? Lang::term_slug( $term ) : '';
		$active = [ 'zone' => $zone ] + self::requested_filters();

		$places = self::all_places();

		$order = Taxonomies::terms();
		$base  = (string) self::archive( PostTypes::PLACE );
		$url   = static function ( array $f ) use ( $base ): string {
			$root = '' !== ( $f['zone'] ?? '' ) ? ( self::zone_url( $f['zone'] ) ?? $base ) : $base;
			return (string) add_query_arg( array_filter( [ 'category' => $f['category'] ?? '', 'profile' => $f['profile'] ?? '' ] ), $root );
		};

		$labels  = [
			'zone'     => [ __( 'Area', 'skye-core' ), __( 'All areas', 'skye-core' ), Taxonomies::ZONE ],
			'category' => [ __( 'Type', 'skye-core' ), __( 'All types', 'skye-core' ), Taxonomies::CATEGORY ],
			'profile'  => [ __( 'Good for', 'skye-core' ), __( 'Everything', 'skye-core' ), Taxonomies::PROFILE ],
		];
		$filters = [];
		foreach ( $labels as $filter => [ $label, $all, $taxonomy ] ) {
			$options = [];
			foreach ( Directory::options( $places, $active, $filter, $order[ $taxonomy ] ) as $o ) {
				// A second click on the active option clears it.
				$o['url']  = $url( [ $filter => $o['active'] ? '' : $o['slug'] ] + $active );
				$options[] = $o;
			}
			$filters[] = [ 'label' => $label, 'all' => [ 'label' => $all, 'url' => $url( [ $filter => '' ] + $active ), 'active' => '' === $active[ $filter ] ], 'options' => $options ];
		}

		$matches = Directory::match( $places, $active );
		$groups  = [];
		foreach ( Directory::by_zone( $matches, $order[ Taxonomies::ZONE ] ) as $g ) {
			$groups[] = [ 'name' => $g['name'], 'url' => '' !== $g['slug'] ? $url( [ 'zone' => $g['slug'] ] + $active ) : null, 'places' => $g['places'] ];
		}

		$view = [
			'filters'   => $filters,
			'groups'    => $groups,
			'places'    => $matches,
			'total'     => count( $matches ),
			'filtered'  => '' !== $active['category'] || '' !== $active['profile'],
			'reset_url' => $url( [ 'zone' => $zone ] ),
			'grouped'   => '' === $zone,
			'active'    => $active,
		];
		if ( $term instanceof \WP_Term ) {
			$view += [
				'eyebrow'    => __( 'What to see', 'skye-core' ),
				'title'      => Text::plain( $term->name ),
				'lead'       => trim( wp_strip_all_tags( $term->description ) ),
				'breadcrumb' => [ [ 'label' => __( 'Home', 'skye-core' ), 'url' => home_url( '/' ) ], [ 'label' => __( 'What to see', 'skye-core' ), 'url' => $base ], [ 'label' => Text::plain( $term->name ) ] ],
			];
		} else {
			$view += [
				'eyebrow' => __( 'The whole island', 'skye-core' ),
				'title'   => __( 'What to see on the Isle of Skye', 'skye-core' ),
				'lead'    => __( 'Every place worth a stop on Skye and on the way there, by area. Each one says how long it takes, what it costs and what to expect.', 'skye-core' ),
			];
		}
		return $view;
	}

	/** [skye_places]: the places directory, or the places of the zone being viewed. */
	public static function places_shortcode(): string {
		return Render\PlaceList::directory( self::places_view() );
	}

	/** Filtered views are for people, not for the index: only the directory and the zone pages are canonical. */
	public static function robots( array $robots ): array {
		// A spot has no page of its own yet: everything about it is on the car and motorhome page.
		if ( is_singular( [ PostTypes::MOTORHOME, PostTypes::EXPERIENCE ] ) || ( self::is_directory() && array_filter( self::requested_filters() ) ) ) {
			$robots['noindex'] = true;
			unset( $robots['index'] );
			// Links stay followable unless the whole site already says otherwise (a private or test site).
			if ( empty( $robots['nofollow'] ) ) {
				$robots['follow'] = true;
			}
		}
		return $robots;
	}

	/** Browser title of the directory and the zone pages: what a visitor would call them. */
	public static function title_parts( array $parts ): array {
		if ( is_front_page() || is_home() ) {
			$parts['title'] = __( 'Everything you need to see the Isle of Skye', 'skye-core' );
			unset( $parts['tagline'] );
		} elseif ( is_post_type_archive( PostTypes::GUIDE ) ) {
			$parts['title'] = __( 'Practical information for the Isle of Skye', 'skye-core' );
		} elseif ( is_post_type_archive( PostTypes::EXPERIENCE ) ) {
			$parts['title'] = __( 'Things to do on the Isle of Skye', 'skye-core' );
		} elseif ( is_post_type_archive( PostTypes::MOTORHOME ) ) {
			$parts['title'] = __( 'Skye by car or motorhome', 'skye-core' );
		} elseif ( is_post_type_archive( PostTypes::PLACE ) ) {
			$parts['title'] = __( 'What to see on the Isle of Skye', 'skye-core' );
		} elseif ( is_tax( Taxonomies::ZONE ) ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				/* translators: %s: name of an area of the island. */
				$parts['title'] = sprintf( __( 'What to see: %s', 'skye-core' ), Text::plain( $term->name ) );
			}
		}
		return $parts;
	}

	/**
	 * Open Graph for the front page, printed first so it wins over the theme's defaults (which otherwise
	 * describe the sample "Hello world!" post). Other pages get theirs from the theme/SEO plugin.
	 */
	public static function open_graph(): void {
		if ( ! ( is_front_page() || is_home() ) ) {
			return;
		}
		$title = __( 'Everything you need to see the Isle of Skye', 'skye-core' );
		$desc  = __( 'Places, routes and how to get there. And if you have no car, we take you from Edinburgh in two or three days.', 'skye-core' );
		printf( "<meta property=\"og:title\" content=\"%s\">\n<meta property=\"og:description\" content=\"%s\">\n<meta name=\"description\" content=\"%s\">\n<meta property=\"og:type\" content=\"website\">\n<meta property=\"og:url\" content=\"%s\">\n", esc_attr( $title ), esc_attr( $desc ), esc_attr( $desc ), esc_url( home_url( '/' ) ) );
	}

	/** Main navigation: the "Skye primary" menu when one is assigned, else the types that have content, in a fixed order. */
	private static function nav_links(): array {
		$links     = [];
		$locations = get_nav_menu_locations();
		$items     = ! empty( $locations['skye_primary'] ) ? wp_get_nav_menu_items( (int) $locations['skye_primary'] ) : [];
		$here      = untrailingslashit( home_url( (string) ( $GLOBALS['wp']->request ?? '' ) ) );
		foreach ( $items ?: [] as $item ) {
			if ( 0 === (int) $item->menu_item_parent ) {
				$links[] = [ 'label' => (string) $item->title, 'url' => (string) $item->url, 'current' => untrailingslashit( (string) $item->url ) === $here ];
			}
		}
		if ( $links ) {
			return $links;
		}
		$current = is_singular() ? (string) get_post_type() : ( is_tax( Taxonomies::ZONE ) ? PostTypes::PLACE : ( is_post_type_archive() ? (string) get_query_var( 'post_type' ) : '' ) );
		return Render\Chrome::menu( self::archives(), $current );
	}

	/** @return array<string, string> Archive url of each content type that has something published. */
	private static function archives(): array {
		$urls = [];
		foreach ( [ PostTypes::TOUR, PostTypes::PLACE, PostTypes::ROUTE, PostTypes::EXPERIENCE, PostTypes::LODGING, PostTypes::MOTORHOME, PostTypes::GUIDE ] as $type ) {
			$url = self::archive( $type );
			if ( $url && (int) ( wp_count_posts( $type )->publish ?? 0 ) > 0 ) {
				$urls[ $type ] = $url;
			}
		}
		return $urls;
	}

	/** @return list<array{label:string, url:string}> The items of a menu location, top level only. */
	private static function menu_location( string $location ): array {
		$locations = get_nav_menu_locations();
		$links     = [];
		foreach ( ! empty( $locations[ $location ] ) ? ( wp_get_nav_menu_items( (int) $locations[ $location ] ) ?: [] ) : [] as $item ) {
			if ( 0 === (int) $item->menu_item_parent ) {
				$links[] = [ 'label' => (string) $item->title, 'url' => (string) $item->url ];
			}
		}
		return $links;
	}

	/** @return list<array{label:string, url:string}> The areas of the island that have places. */
	private static function zone_links(): array {
		$links = [];
		$terms = get_terms( [ 'taxonomy' => Taxonomies::ZONE, 'hide_empty' => true, 'orderby' => 'name' ] );
		foreach ( is_array( $terms ) ? $terms : [] as $term ) {
			$url = get_term_link( $term );
			if ( is_string( $url ) ) {
				$links[] = [ 'label' => Text::plain( $term->name ), 'url' => $url ];
			}
		}
		return $links;
	}

	/** @return list<array{label:string, url:string}> Every practical guide, by title. */
	private static function guide_links(): array {
		$links = [];
		foreach ( get_posts( [ 'post_type' => PostTypes::GUIDE, 'post_status' => 'publish', 'suppress_filters' => false, 'posts_per_page' => 12, 'orderby' => 'menu_order title', 'order' => 'ASC' ] ) as $post ) {
			$links[] = [ 'label' => Text::title( $post ), 'url' => (string) get_permalink( $post ) ];
		}
		return $links;
	}

	/** @return list<array{code:string,label:string,url:string,active:bool}> From WPML; empty without it. */
	private static function languages(): array {
		$out = [];
		foreach ( (array) apply_filters( 'wpml_active_languages', [], [ 'skip_missing' => 0, 'orderby' => 'code' ] ) as $l ) {
			if ( is_array( $l ) && isset( $l['language_code'], $l['url'] ) ) {
				$out[] = [ 'code' => (string) $l['language_code'], 'label' => (string) ( $l['native_name'] ?? $l['language_code'] ), 'url' => Urls::localize( (string) $l['url'], (string) $l['language_code'] ), 'active' => ! empty( $l['active'] ) ];
			}
		}
		return $out;
	}

	public static function header_shortcode(): string {
		$tours = self::archive( PostTypes::TOUR );
		return Render\Chrome::header(
			[
				'home'      => home_url( '/' ),
				'links'     => self::nav_links(),
				'languages' => self::languages(),
				'cta'       => $tours ? [ 'label' => __( 'Book a tour', 'skye-core' ), 'url' => $tours ] : null,
			]
		);
	}

	public static function footer_shortcode(): string {
		$urls = self::archives();
		$pick = static function ( array $labels ) use ( $urls ): array {
			$links = [];
			foreach ( $labels as $type => $label ) {
				if ( isset( $urls[ $type ] ) ) {
					$links[] = [ 'label' => $label, 'url' => $urls[ $type ] ];
				}
			}
			return $links;
		};
		return Render\Chrome::footer(
			[
				'home'      => home_url( '/' ),
				'tagline'   => __( 'Visitor information for the Isle of Skye.', 'skye-core' ),
				'columns'   => [
					[ 'title' => __( 'Explore', 'skye-core' ), 'links' => $pick( [ PostTypes::PLACE => __( 'What to see', 'skye-core' ), PostTypes::ROUTE => __( 'Routes', 'skye-core' ), PostTypes::EXPERIENCE => __( 'Things to do', 'skye-core' ) ] ) ],
					[ 'title' => __( 'Areas of the island', 'skye-core' ), 'links' => self::zone_links() ],
					[ 'title' => __( 'Practical information', 'skye-core' ), 'links' => self::guide_links() ],
					[ 'title' => __( 'Book', 'skye-core' ), 'links' => $pick( [ PostTypes::TOUR => __( 'Tours from Edinburgh', 'skye-core' ), PostTypes::LODGING => __( 'Where to stay', 'skye-core' ), PostTypes::MOTORHOME => __( 'Car and motorhome', 'skye-core' ) ] ) ],
				],
				'languages' => self::languages(),
				'brands'    => array_column( Brands::all(), 'title' ),
				'legal'     => self::menu_location( 'skye_legal' ),
				/* translators: %s: the year. */
				'copyright' => sprintf( __( '© %s ShyPig', 'skye-core' ), gmdate( 'Y' ) ),
			]
		);
	}
}
