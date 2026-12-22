<?php
/**
 * An object cache that outlives the objects using it, as Redis does between requests.
 */

declare( strict_types=1 );

namespace Zactonz\AiConnectorForOpenRouter\Tests\Support;

use WordPress\AiClient\AiClient;

// WordPress ships the cache contract under a namespace of its own, Composer does not.
class_alias(
	( new \ReflectionMethod( AiClient::class, 'setCache' ) )->getParameters()[0]->getType()->getName(),
	__NAMESPACE__ . '\CacheContract'
);

class MemoryCache implements CacheContract {

	/** @var array<string, string> Serialized values, so nothing survives by reference. */
	public $values = array();

	/** @var array<string, mixed> */
	public $lifetimes = array();

	public function get( $key, $default = null ) {
		return isset( $this->values[ $key ] ) ? unserialize( $this->values[ $key ] ) : $default;
	}

	public function set( $key, $value, $ttl = null ) {
		$this->values[ $key ]    = serialize( $value );
		$this->lifetimes[ $key ] = $ttl;
		return true;
	}

	public function delete( $key ) {
		unset( $this->values[ $key ], $this->lifetimes[ $key ] );
		return true;
	}

	public function clear() {
		$this->values = array();
		return true;
	}

	public function has( $key ) {
		return isset( $this->values[ $key ] );
	}

	public function getMultiple( $keys, $default = null ) {
		$found = array();
		foreach ( $keys as $key ) {
			$found[ $key ] = $this->get( $key, $default );
		}
		return $found;
	}

	public function setMultiple( $values, $ttl = null ) {
		foreach ( $values as $key => $value ) {
			$this->set( $key, $value, $ttl );
		}
		return true;
	}

	public function deleteMultiple( $keys ) {
		foreach ( $keys as $key ) {
			$this->delete( $key );
		}
		return true;
	}
}
