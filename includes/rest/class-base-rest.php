<?php // phpcs:ignore

namespace WINV\Includes\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Base Rest
 */
abstract class BaseRest {

	/**
	 * Namespace
	 *
	 * @var string
	 */
	private $namespace = 'wow-pdf-invoices-packing-slips/v1';

	/**
	 * Register routes
	 *
	 * @return void
	 */
	public function register_routes() {
		$routes = $this->get_routes();
		foreach ( $routes as $route ) {
			$path = $this->build_path( $this->get_route_path(), $route['path'] );
			register_rest_route(
				$this->get_namespace(),
				$path,
				array(
					'methods'             => $route['methods'],
					'callback'            => $route['callback'],
					'permission_callback' => $route['permission_callback'] ?? array( $this, 'check_permission' ),
					'args'                => isset( $route['args'] ) ? $route['args'] : array(),
				)
			);
		}
	}

	/**
	 * Get the REST namespace for this controller.
	 *
	 * @return string
	 */
	protected function get_namespace(): string {
		return $this->namespace;
	}

	/**
	 * Build path
	 *
	 * @param string $route_path route path.
	 * @param string $sub_path  sub path.
	 * @return string
	 */
	private function build_path( $route_path, $sub_path ) {
		return '/' . trim( $route_path, '/' ) . '/' . trim( $sub_path, '/' );
	}

	/**
	 * Route path
	 *
	 * @return string
	 */
	abstract public function get_route_path();

	/**
	 * Get routes
	 *
	 * @return array
	 */
	abstract public function get_routes();

	/**
	 * Check route permission
	 *
	 * @return bool
	 */
	abstract public function check_permission();
}
