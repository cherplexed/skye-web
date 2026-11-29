<?php
declare(strict_types=1);

namespace Skye\Tests;

use PHPUnit\Framework\TestCase;
use Skye\Fields;
use Skye\PostTypes;
use Skye\Taxonomies;

/** Guards the contract: seed data and ACF JSON must agree with Fields.php. */
final class SchemaTest extends TestCase {

	public function test_seed_places_only_use_known_fields_and_terms(): void {
		$seed   = json_decode( (string) file_get_contents( __DIR__ . '/../../seed/places.json' ), true, 512, JSON_THROW_ON_ERROR );
		$fields = Fields::place();
		$terms  = Taxonomies::terms();
		$known  = array_keys( $fields );
		$extra  = [ 'slug', 'title', 'content', 'zone', 'categories', 'profiles', 'audioguide' ];

		foreach ( $seed['places'] as $p ) {
			foreach ( array_keys( $p ) as $k ) {
				self::assertTrue( in_array( $k, $known, true ) || in_array( $k, $extra, true ), "Unknown field '$k' in {$p['slug']}" );
			}
			self::assertArrayHasKey( $p['zone'], $terms[ Taxonomies::ZONE ], "{$p['slug']}: zone" );
			foreach ( $p['categories'] as $c ) {
				self::assertArrayHasKey( $c, $terms[ Taxonomies::CATEGORY ], "{$p['slug']}: category $c" );
			}
			foreach ( $p['profiles'] as $c ) {
				self::assertArrayHasKey( $c, $terms[ Taxonomies::PROFILE ], "{$p['slug']}: profile $c" );
			}
			foreach ( $p['suitable_for'] as $s ) {
				self::assertArrayHasKey( $s, $fields['suitable_for']['choices'], "{$p['slug']}: suitable_for $s" );
			}
			foreach ( $p['services_nearby'] as $s ) {
				self::assertArrayHasKey( $s, $fields['services_nearby']['choices'], "{$p['slug']}: services_nearby $s" );
			}
			self::assertArrayHasKey( $p['difficulty'], $fields['difficulty']['choices'] );
			self::assertArrayHasKey( $p['price_type'], $fields['price_type']['choices'] );
			self::assertArrayHasKey( $p['motorhome_parking'], $fields['motorhome_parking']['choices'] );
			self::assertLessThanOrEqual( 160, mb_strlen( $p['summary'] ), "{$p['slug']}: summary > 160 chars" );
			self::assertIsFloat( $p['location']['lat'] );
		}
		self::assertCount( 46, $seed['places'] );
	}

	public function test_seed_spots_only_use_known_fields_choices_and_zones(): void {
		$seed   = json_decode( (string) file_get_contents( __DIR__ . '/../../seed/spots.json' ), true, 512, JSON_THROW_ON_ERROR );
		$fields = Fields::motorhome_spot();
		$zones  = Taxonomies::terms()[ Taxonomies::ZONE ];
		$slugs  = [];
		foreach ( $seed['spots'] as $s ) {
			$slugs[] = $s['slug'];
			foreach ( array_keys( $s ) as $k ) {
				self::assertTrue( isset( $fields[ $k ] ) || in_array( $k, [ 'slug', 'title', 'zone' ], true ), "Unknown field '$k' in {$s['slug']}" );
			}
			self::assertArrayHasKey( $s['zone'], $zones, "{$s['slug']}: zone" );
			self::assertArrayHasKey( $s['spot_type'], $fields['spot_type']['choices'], "{$s['slug']}: spot_type" );
			foreach ( $s['services'] as $service ) {
				self::assertArrayHasKey( $service, $fields['services']['choices'], "{$s['slug']}: service $service" );
			}
			// Nothing is published without saying where it comes from, and a spot is booked or it is not.
			self::assertNotEmpty( $s['sources'], "{$s['slug']}: sources" );
			foreach ( $s['sources'] as $src ) {
				self::assertSame( 1, preg_match( '#^https?://#', $src['url'] ), "{$s['slug']}: source url" );
				self::assertTrue( '' !== trim( $src['title'] ), "{$s['slug']}: source title" );
			}
			self::assertTrue( empty( $s['booking_url'] ) !== empty( $s['no_booking'] ), "{$s['slug']}: booking_url or no_booking, one of them" );
			self::assertTrue( '' !== trim( $s['notes'] ), "{$s['slug']}: notes" );
		}
		self::assertSame( $slugs, array_unique( $slugs ) );
		self::assertCount( 13, $seed['spots'] );
	}

	public function test_seed_experiences_only_use_known_fields_and_always_name_their_sources(): void {
		$seed   = json_decode( (string) file_get_contents( __DIR__ . '/../../seed/experiences.json' ), true, 512, JSON_THROW_ON_ERROR );
		$places = array_column( json_decode( (string) file_get_contents( __DIR__ . '/../../seed/places.json' ), true, 512, JSON_THROW_ON_ERROR )['places'], 'slug' );
		$fields = Fields::experience();
		$zones  = Taxonomies::terms()[ Taxonomies::ZONE ];
		$slugs  = [];
		foreach ( $seed['experiences'] as $x ) {
			$slugs[] = $x['slug'];
			foreach ( array_keys( $x ) as $k ) {
				self::assertTrue( isset( $fields[ $k ] ) || in_array( $k, [ 'slug', 'title', 'content', 'zone' ], true ), "Unknown field '$k' in {$x['slug']}" );
			}
			self::assertArrayHasKey( $x['zone'], $zones, "{$x['slug']}: zone" );
			self::assertArrayHasKey( $x['experience_type'], $fields['experience_type']['choices'], "{$x['slug']}: experience_type" );
			foreach ( $x['languages'] as $code ) {
				self::assertArrayHasKey( $code, $fields['languages']['choices'], "{$x['slug']}: language $code" );
			}
			foreach ( $x['suitable_for'] ?? [] as $who ) {
				self::assertArrayHasKey( $who, $fields['suitable_for']['choices'], "{$x['slug']}: suitable_for $who" );
			}
			foreach ( $x['departure_place'] ?? [] as $place ) {
				self::assertContains( $place, $places, "{$x['slug']}: departure_place" );
			}
			self::assertTrue( '' !== trim( $x['provider'] ) && '' !== trim( $x['summary'] ) && '' !== trim( $x['content'] ), "{$x['slug']}: provider, summary and text" );
			self::assertTrue( strlen( $x['summary'] ) <= 160, "{$x['slug']}: summary fits in 160 characters" );
			self::assertNotEmpty( $x['sources'], "{$x['slug']}: sources" );
			foreach ( $x['sources'] as $src ) {
				self::assertSame( 1, preg_match( '#^https?://#i', $src['url'] ), "{$x['slug']}: source url" );
			}
			self::assertArrayNotHasKey( 'commission_pct', $x, 'nothing internal in a public seed' );
		}
		self::assertSame( $slugs, array_unique( $slugs ) );
	}

	public function test_seed_tours_answer_the_questions_asked_before_booking(): void {
		$seed = json_decode( (string) file_get_contents( __DIR__ . '/../../seed/tours.json' ), true, 512, JSON_THROW_ON_ERROR );
		foreach ( $seed['tours'] as $t ) {
			self::assertTrue( count( $t['faq'] ) >= 15, $t['slug'] );
			self::assertNotEmpty( $t['sources'], $t['slug'] );
			$questions = array_column( $t['faq'], 'question' );
			self::assertSame( $questions, array_unique( $questions ), "{$t['slug']}: a question is asked twice" );
			foreach ( $t['faq'] as $row ) {
				self::assertSame( '?', substr( $row['question'], -1 ), $row['question'] );
				self::assertTrue( '' !== trim( $row['answer'] ), $row['question'] );
			}
		}
	}

	public function test_acf_json_matches_fields_for_every_type(): void {
		foreach ( Fields::all() as $type => $fields ) {
			$json  = json_decode( (string) file_get_contents( SKYE_CORE_DIR . "/acf-json/group_skye_$type.json" ), true, 512, JSON_THROW_ON_ERROR );
			$names = array_column( $json['fields'], 'name' );
			self::assertSame( array_keys( $fields ), $names, $type );
			self::assertSame( $type, $json['location'][0][0]['value'] );
		}
	}

	public function test_every_content_type_has_a_schema_and_valid_definitions(): void {
		self::assertSame( [], array_diff( PostTypes::all(), array_keys( Fields::all() ) ) );
		$types = [ 'text', 'textarea', 'html', 'number', 'bool', 'enum', 'checkboxes', 'latlng', 'image', 'gallery', 'repeater', 'relation', 'file', 'url' ];
		$check = static function ( array $fields, string $path ) use ( &$check, $types ): void {
			foreach ( $fields as $name => $def ) {
				self::assertMatchesRegularExpression( '/^[a-z][a-z0-9_]*$/', $name, "$path.$name" );
				self::assertContains( $def['type'], $types, "$path.$name" );
				self::assertIsBool( $def['i18n'], "$path.$name" );
				if ( in_array( $def['type'], [ 'enum', 'checkboxes' ], true ) ) {
					self::assertNotEmpty( $def['choices'], "$path.$name" );
				}
				if ( 'enum' === $def['type'] && array_key_exists( 'default', $def ) ) {
					self::assertArrayHasKey( $def['default'], $def['choices'], "$path.$name default" );
				}
				if ( 'relation' === $def['type'] ) {
					self::assertContains( $def['to'], PostTypes::all(), "$path.$name" );
				}
				if ( 'repeater' === $def['type'] ) {
					$check( $def['sub'], "$path.$name" );
				}
			}
		};
		foreach ( Fields::all() as $type => $fields ) {
			$check( $fields, $type );
		}
	}

	public function test_internal_fields_are_not_public(): void {
		self::assertNotContains( 'commission_pct', Fields::public_names( PostTypes::EXPERIENCE ) );
		self::assertContains( 'booking_url', Fields::public_names( PostTypes::EXPERIENCE ) );
	}
}
