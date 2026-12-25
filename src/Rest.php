<?php
/**
 * REST routes for the screen (SPEC §9: every action is a call here, there is no form handler).
 *
 * @package Performant\VisualRegression
 */

namespace Performant\VisualRegression;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Routes under `performant-vrt/v1` for pages and Before runs. Each route needs the capability (filter
 * `perfvrt_capability`) and, for cookie sign-in, WordPress's REST nonce. Errors are WP_Errors.
 */
final class Rest {

	public const NAMESPACE = 'performant-vrt/v1';


	private const RUN = '(?P<run>[0-9a-f]{32})';

	/**
	 * Hook the route registration.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the milestone 1 routes.
	 */
	public static function routes(): void {
		$can = array( self::class, 'can' );
		register_rest_route(
			self::NAMESPACE,
			'/results',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'results' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/results/(?P<page>\d+)/(?P<width>[a-z]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'result' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/results/accept',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'accept' ),
				'permission_callback' => $can,
				'args'                => array(
					'pages' => array(
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/pages',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( self::class, 'list_pages' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'add_page' ),
					'permission_callback' => $can,
					'args'                => array(
						'url' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/suggestions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'suggestions' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/pages/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( self::class, 'delete_page' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/pages/(?P<id>\d+)/widths',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'set_page_widths' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/pages/(?P<id>\d+)/ignores',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( self::class, 'ignore_part' ),
					'permission_callback' => $can,
					'args'                => array(
						'key' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( self::class, 'unignore_part' ),
					'permission_callback' => $can,
					'args'                => array(
						'key' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'save_settings' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/runs',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'start_run' ),
				'permission_callback' => $can,
				'args'                => array(
					'type'  => array(
						'type'     => 'string',
						'enum'     => array( 'before', 'check' ),
						'required' => true,
					),
					'pages' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/runs/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'cancel_run' ),
				'permission_callback' => $can,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/runs/' . self::RUN . '/captures',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'save_capture' ),
				'permission_callback' => $can,
				'args'                => array(
					'page'    => array(
						'type'     => 'integer',
						'required' => true,
					),
					'width'   => array(
						'type'     => 'string',
						'enum'     => CaptureStore::WIDTHS,
						'required' => true,
					),
					'pass'    => array(
						'type'     => 'integer',
						'required' => true,
					),
					'state'   => array(
						'type'     => 'string',
						'enum'     => CaptureStore::STATES,
						'required' => true,
					),
					'status'  => array( 'type' => array( 'integer', 'null' ) ),
					'capture' => array( 'type' => 'string' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/runs/' . self::RUN . '/finish',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'finish_run' ),
				'permission_callback' => $can,
			)
		);
	}

	/**
	 * Permission for every route: 401 when logged out, 403 without the capability.
	 *
	 * @return true|WP_Error
	 */
	public static function can() {
		if ( current_user_can( (string) apply_filters( 'perfvrt_capability', 'manage_options' ) ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to do that.', 'performant-visual-regression-testing' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * GET /results: the last check.
	 */
	public static function results(): WP_REST_Response {
		return new WP_REST_Response( Results::summary(), 200 );
	}

	/**
	 * GET /results/<page>/<width>: one result's differences and both captures' boxes.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function result( WP_REST_Request $request ) {
		$detail = Results::detail( (int) $request['page'], (string) $request['width'] );
		if ( null === $detail || null === $detail['result'] ) {
			return new WP_Error( 'perfvrt_no_result', __( 'That result does not exist.', 'performant-visual-regression-testing' ), array( 'status' => 404 ) );
		}
		return new WP_REST_Response(
			array(
				'result'     => $detail['result'],
				'diff'       => $detail['diff'],
				'diff_count' => $detail['diff_count'],
				'before'     => $detail['before'],
				'now'        => $detail['now'],
			),
			200
		);
	}

	/**
	 * POST /results/accept: make the check the new Before for the pages given, or all.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function accept( WP_REST_Request $request ) {
		$busy = self::busy();
		if ( $busy ) {
			return $busy;
		}
		$result = Results::accept( $request['pages'] );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * GET /pages.
	 */
	public static function list_pages(): WP_REST_Response {
		$pages = array();
		foreach ( Pages::all() as $page ) {
			$pages[] = array_merge( $page, self::widths_of( $page ) );
		}
		return new WP_REST_Response( $pages, 200 );
	}

	/**
	 * GET /suggestions: public addresses worth watching, read from the site's own content. Read only, so it answers during a run.
	 */
	public static function suggestions(): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'suggestions' => Suggestions::all(),
				'at_cap'      => count( Pages::all() ) >= Pages::max_pages(),
			),
			200
		);
	}

	/**
	 * The widths in use for a page and whether it has its own list.
	 *
	 * @param array<string, mixed> $page The page.
	 * @return array{widths: string[], own: bool}
	 */
	private static function widths_of( array $page ): array {
		return array(
			'widths' => Widths::for_page( $page ),
			'own'    => isset( $page['widths'] ),
		);
	}

	/**
	 * POST /pages/<id>/widths: choose the widths a page is checked at, or null for the site's (F9).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function set_page_widths( WP_REST_Request $request ) {
		$id   = (int) $request['id'];
		$page = Pages::get( $id );
		if ( null === $page ) {
			return new WP_Error( 'perfvrt_no_page', __( 'That page is not watched.', 'performant-visual-regression-testing' ), array( 'status' => 404 ) );
		}
		$params = (array) $request->get_json_params();
		if ( ! $params ) {
			$params = $request->get_body_params();
		}
		$widths = array_key_exists( 'widths', $params ) ? $params['widths'] : false;
		if ( null !== $widths && ( ! is_array( $widths ) || ! self::valid_widths( $widths ) || array_values( $widths ) !== $widths ) ) {
			return new WP_Error(
				'perfvrt_bad_width',
				__( 'Keep at least one width ticked.', 'performant-visual-regression-testing' ),
				array(
					'status' => 400,
					'field'  => 'widths',
				)
			);
		}
		$busy = self::busy();
		if ( $busy ) {
			return $busy;
		}
		$saved = Pages::set_widths( $id, $widths );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		return new WP_REST_Response( array_merge( array( 'id' => $id ), self::widths_of( $saved ) ), 200 );
	}

	/**
	 * POST /pages.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function add_page( WP_REST_Request $request ) {
		$busy = self::busy();
		if ( $busy ) {
			return $busy;
		}
		$page = Pages::add( (string) $request['url'] );
		return is_wp_error( $page ) ? $page : new WP_REST_Response( $page, 201 );
	}

	/**
	 * DELETE /pages/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_page( WP_REST_Request $request ) {
		$busy = self::busy();
		if ( $busy ) {
			return $busy;
		}
		$id     = (int) $request['id'];
		$result = Pages::remove( $id );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $id,
			),
			200
		);
	}

	/**
	 * POST /pages/<id>/ignores: leave a part out of the page's checks and compare again.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function ignore_part( WP_REST_Request $request ) {
		$busy = self::busy();
		if ( $busy ) {
			return $busy;
		}
		$id   = (int) $request['id'];
		$key  = (string) $request['key'];
		$page = Pages::ignore( $id, $key, Results::part_name( $id, $key ) );
		return self::ignores_response( $id, $page );
	}

	/**
	 * DELETE /pages/<id>/ignores: stop leaving a part out and compare again.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function unignore_part( WP_REST_Request $request ) {
		$busy = self::busy();
		if ( $busy ) {
			return $busy;
		}
		$id = (int) $request['id'];
		return self::ignores_response( $id, Pages::unignore( $id, (string) $request['key'] ) );
	}

	/**
	 * Compare again and answer with the page's ignore list and new results.
	 *
	 * @param int                           $id   Page id.
	 * @param array<string, mixed>|WP_Error $page What Pages returned.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function ignores_response( int $id, $page ) {
		if ( is_wp_error( $page ) ) {
			return $page;
		}
		Results::compare_again( $id );
		return new WP_REST_Response(
			array(
				'ignores' => Pages::ignore_list( $page ),
				'results' => Results::for_page( $id ),
			),
			200
		);
	}

	/**
	 * POST /settings: the widths in use and "Keep data" (F7). Either or both.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$params = is_array( $params ) ? $params : $request->get_body_params();
		$has_w  = array_key_exists( 'widths', $params );
		$has_k  = array_key_exists( 'keep_data', $params );
		if ( ! $has_w && ! $has_k ) {
			return self::bad_settings( 'widths', __( 'Keep at least one width ticked.', 'performant-visual-regression-testing' ) );
		}
		$widths = $has_w ? $params['widths'] : null;
		if ( $has_w && self::unknown_width( $widths ) ) {
			return new WP_Error(
				'perfvrt_bad_width',
				__( 'That width is not one this plugin knows.', 'performant-visual-regression-testing' ),
				array(
					'status' => 400,
					'field'  => 'widths',
				)
			);
		}
		if ( $has_w && ! self::valid_widths( $widths ) ) {
			return self::bad_settings( 'widths', __( 'Keep at least one width ticked.', 'performant-visual-regression-testing' ) );
		}
		if ( $has_k && ! is_bool( $params['keep_data'] ) ) {
			return self::bad_settings( 'keep_data', __( 'Keep data must be on or off.', 'performant-visual-regression-testing' ) );
		}
		$busy = self::busy();
		if ( $busy ) {
			return $busy;
		}
		if ( $has_w ) {
			update_option( 'perfvrt_settings', array( 'widths' => array_values( array_intersect( Widths::ALL, $widths ) ) ), false );
		}
		if ( $has_k ) {
			update_option( 'perfvrt_keep_data', $params['keep_data'], false );
		}
		return new WP_REST_Response(
			array(
				'widths'    => array_keys( Runs::widths() ),
				'keep_data' => (bool) get_option( 'perfvrt_keep_data' ),
			),
			200
		);
	}

	/**
	 * Whether a list holds a name that is not a known width (ignoring non-strings, which are a plain bad list).
	 *
	 * @param mixed $widths The widths from the request.
	 */
	private static function unknown_width( $widths ): bool {
		return is_array( $widths ) && array() !== array_diff( array_filter( $widths, 'is_string' ), Widths::ALL );
	}

	/**
	 * A non-empty list of known width names. Every element must be a string
	 * before array_diff() compares it: array_diff() casts elements to strings,
	 * so a nested array would raise a notice in debug.log.
	 *
	 * @param mixed $widths The widths from the request.
	 */
	private static function valid_widths( $widths ): bool {
		return is_array( $widths )
			&& array() !== $widths
			&& array_filter( $widths, 'is_string' ) === $widths
			&& array() === array_diff( $widths, Widths::ALL );
	}

	/**
	 * A 400 for a bad setting, naming the field.
	 *
	 * @param string $field   The field.
	 * @param string $message What to tell the user.
	 */
	private static function bad_settings( string $field, string $message ): WP_Error {
		return new WP_Error(
			'perfvrt_bad_settings',
			$message,
			array(
				'status' => 400,
				'field'  => $field,
			)
		);
	}

	/**
	 * POST /runs.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function start_run( WP_REST_Request $request ) {
		$pages  = $request['pages'];
		$result = Runs::start( (string) $request['type'], is_array( $pages ) ? $pages : null, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return 'perfvrt_busy' === $result->get_error_code() ? ( self::busy() ?? $result ) : $result;
		}
		return new WP_REST_Response( $result, 201 );
	}

	/**
	 * POST /runs/cancel.
	 */
	public static function cancel_run(): WP_REST_Response {
		wp_cache_delete( Runs::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$existed = is_array( get_option( Runs::OPTION, false ) );
		Runs::cancel();
		return new WP_REST_Response( array( 'cancelled' => $existed ), 200 );
	}

	/**
	 * POST /runs/<run>/captures.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_capture( WP_REST_Request $request ) {
		$status  = $request['status'];
		$capture = $request['capture'];
		$result  = Runs::save(
			(string) $request['run'],
			(int) $request['page'],
			(string) $request['width'],
			(int) $request['pass'],
			(string) $request['state'],
			null === $status ? null : (int) $status,
			null === $capture ? null : (string) $capture
		);
		return is_wp_error( $result ) ? $result : new WP_REST_Response( array( 'saved' => true ), 200 );
	}

	/**
	 * POST /runs/<run>/finish.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function finish_run( WP_REST_Request $request ) {
		$result = Runs::finish( (string) $request['run'] );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( $result, 200 );
	}

	/**
	 * F4's 409 while a run is active, or null when none is.
	 */
	private static function busy(): ?WP_Error {
		$run = Runs::active();
		if ( null === $run ) {
			return null;
		}
		$user = get_userdata( (int) $run['user'] );
		$name = $user ? $user->display_name : '';
		/* translators: 1: administrator's name, 2: time of day. */
		$text = __( 'A run started by %1$s at %2$s is in progress.', 'performant-visual-regression-testing' );
		return new WP_Error(
			'perfvrt_busy',
			sprintf( $text, $name, wp_date( (string) get_option( 'time_format' ), (int) $run['started'] ) ),
			array(
				'status'  => 409,
				'user'    => $name,
				'started' => (int) $run['started'],
			)
		);
	}
}
