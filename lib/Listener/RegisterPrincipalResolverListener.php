<?php
/**
 * Register Principal Resolver Listener
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Hands OpenRegister's flow engine the principal type humaniq owns:
 * `function`, a job function whose current holders answer a step
 * (openregister flow-typed-principals 8.1). Registered by class name behind a
 * class_exists() guard, so an instance without OpenRegister never loads it.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use OCA\Humaniq\Flow\FunctionPrincipalResolver;
use OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Registers the job-function resolver with the flow engine.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
 */
class RegisterPrincipalResolverListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param FunctionPrincipalResolver $resolver The `function` resolver.
	 * @param LoggerInterface           $logger   Says why the type was not offered.
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
	 */
	public function __construct(
		private readonly FunctionPrincipalResolver $resolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Register the resolver when the engine asks for them.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof RegisterPrincipalResolversEvent === false) {
			return;
		}

		try {
			$event->registerResolver(resolver: $this->resolver);
		} catch (Throwable $e) {
			// Another app already claims `function`: the engine refuses the
			// second claim, and the instance keeps the first rather than failing.
			$this->logger->warning(
				'humaniq: the function principal type was not offered to the flow engine',
				['error' => $e->getMessage()]
			);
		}
	}//end handle()
}//end class
