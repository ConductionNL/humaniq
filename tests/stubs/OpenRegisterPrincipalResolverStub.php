<?php
/**
 * Stand-ins for openregister's principal resolver contract
 * (lib/Service/Flow/Principal on openregister main), signatures copied.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Principal;

/**
 * Turns a typed principal id into the user ids who may answer.
 */
interface IPrincipalResolver {

	/**
	 * The principal type this resolver answers for.
	 *
	 * @return string
	 */
	public function type(): string;

	/**
	 * The user ids behind a principal id.
	 *
	 * @param string $id The principal id.
	 *
	 * @return array<int, string>
	 */
	public function resolve(string $id): array;
}//end interface

/**
 * Carries the registry an app registers its resolver on.
 */
class RegisterPrincipalResolversEvent extends \OCP\EventDispatcher\Event {

	/**
	 * Registered resolvers by type.
	 *
	 * @var array<string, IPrincipalResolver>
	 */
	public array $resolvers = [];

	/**
	 * Register a resolver; a second claim on one type is refused.
	 *
	 * @param IPrincipalResolver $resolver The resolver.
	 *
	 * @return void
	 */
	public function registerResolver(IPrincipalResolver $resolver): void {
		if (isset($this->resolvers[$resolver->type()]) === true) {
			throw new \UnexpectedValueException('Principal type already claimed: ' . $resolver->type());
		}

		$this->resolvers[$resolver->type()] = $resolver;
	}//end registerResolver()
}//end class
