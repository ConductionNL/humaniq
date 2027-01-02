<?php

/**
 * Humaniq ObjectLinkResolver
 *
 * The address of an object in the app that owns it, for a close-day row.
 *
 * @category Service
 * @package  OCA\Humaniq\Service\DayTimeline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-the-days-proposal-per-object-req-dtl-cd-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Resolves the owning app's address of a timeline object through OpenRegister's deep-link registry.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-the-days-proposal-per-object-req-dtl-cd-001
 */
class ObjectLinkResolver {

	private const REGISTRY = 'OCA\OpenRegister\Service\DeepLinkRegistryService';

	private const OBJECTS = 'OCA\OpenRegister\Service\ObjectService';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy OpenRegister lookups).
	 */
	public function __construct(private readonly ContainerInterface $container) {

	}//end __construct()

	/**
	 * The address of an object, or null when no app registered it, the caller may not read it or OpenRegister is absent.
	 *
	 * The key is `register/schema/id`. The object is read under the caller's own access, so a row the caller cannot read gets no address.
	 *
	 * @param string $object The object's key.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-the-days-proposal-per-object-req-dtl-cd-001
	 */
	public function urlFor(string $object): ?string {
		$key = $this->parseKey(object: $object);
		if ($key === null || class_exists(self::REGISTRY) === false || class_exists(self::OBJECTS) === false) {
			return null;
		}

		try {
			return $this->lookUp(key: $key);
		} catch (Throwable) {
			return null;
		}
	}//end urlFor()

	/**
	 * Splits a `register/schema/id` key, or null when it is not numeric register and schema with an id.
	 *
	 * @param string $object The object's key.
	 *
	 * @return array{register: int, schema: int, id: string}|null
	 */
	private function parseKey(string $object): ?array {
		$parts = explode('/', $object);
		if (count($parts) !== 3 || ctype_digit($parts[0]) === false || ctype_digit($parts[1]) === false || $parts[2] === '') {
			return null;
		}

		return ['register' => (int)$parts[0], 'schema' => (int)$parts[1], 'id' => $parts[2]];
	}//end parseKey()

	/**
	 * Reads the object under the caller's access and asks the registry for its address.
	 *
	 * @param array{register: int, schema: int, id: string} $key The parsed key.
	 *
	 * @return string|null
	 */
	private function lookUp(array $key): ?string {
		$entity = (clone $this->container->get(self::OBJECTS))->find(id: $key['id']);
		if ($entity === null) {
			return null;
		}

		return $this->container->get(self::REGISTRY)->resolveUrl(registerId: $key['register'], schemaId: $key['schema'], objectData: (array)$entity->getObject());
	}//end lookUp()
}//end class
