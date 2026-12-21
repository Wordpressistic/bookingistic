<?php
/**
 * Bookingistic's two-tool server, using the optional official WordPress MCP Adapter.
 *
 * @package Bookingistic
 */

namespace Bookingistic\Integrations\AI;

use WP\MCP\Core\McpAdapter;
use WP\MCP\Infrastructure\ErrorHandling\NullMcpErrorHandler;
use WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler;
use WP\MCP\Transport\HttpTransport;

defined( 'ABSPATH' ) || exit;

final class Read_Only_Server {

	public const ID = 'bookingistic-read-only';
	public const NAMESPACE = 'bookingistic-mcp/v1';
	public const PATH = 'read-only';
	public const MIN_ADAPTER = '0.7.4';

	public static function adapter_is_supported(): bool {
		return defined( 'WP_MCP_VERSION' ) && version_compare( (string) constant( 'WP_MCP_VERSION' ), self::MIN_ADAPTER, '>=' )
			&& class_exists( McpAdapter::class ) && class_exists( HttpTransport::class );
	}

	public static function endpoint_url(): string {
		return rest_url( self::NAMESPACE . '/' . self::PATH );
	}

	/**
	 * Do not change the adapter's default server, other plugins' tools, or any
	 * existing WPistic/Bridgistic hostname. This is a separate local REST route.
	 *
	 * @param McpAdapter $adapter Official adapter instance.
	 */
	public static function register( $adapter ): void {
		if ( ! Read_Only_Abilities::is_enabled() || ! Read_Only_Abilities::is_supported()
			|| ! self::adapter_is_supported() || ! $adapter instanceof McpAdapter ) {
			return;
		}

		$adapter->create_server(
			self::ID,
			self::NAMESPACE,
			self::PATH,
			__( 'Bookingistic read-only', 'bookingistic' ),
			__( 'List active services and check availability. No booking changes or customer records.', 'bookingistic' ),
			BOOKINGISTIC_VERSION,
			[ HttpTransport::class ],
			NullMcpErrorHandler::class,
			NullMcpObservabilityHandler::class,
			[ Read_Only_Abilities::SERVICES, Read_Only_Abilities::AVAILABILITY ],
			[],
			[],
			[ Read_Only_Abilities::class, 'can_read' ]
		);
	}
}
