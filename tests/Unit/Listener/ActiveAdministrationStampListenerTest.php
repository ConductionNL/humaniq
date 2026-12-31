<?php

/**
 * Tests for ActiveAdministrationStampListener.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/multi-administratie/spec.md#requirement-a-created-record-lands-in-the-active-administratie-req-multi-021
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\ActiveAdministrationStampListener;
use OCA\Humaniq\Service\AdministrationService;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A new scoped record lands in the creating user's active administratie.
 */
#[CoversClass(\OCA\Humaniq\Listener\ActiveAdministrationStampListener::class)]
#[UsesClass(\OCA\Humaniq\Service\InternalWriteMarker::class)]
class ActiveAdministrationStampListenerTest extends TestCase {

	private const SCOPED = '12';

	private const UNSCOPED = '13';

	private const OWN_REGISTER = '5';

	private const OTHER_REGISTER = '6';

	/**
	 * The write marker.
	 *
	 * @var InternalWriteMarker
	 */
	private InternalWriteMarker $marker;

	/**
	 * Set up the marker.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->marker = new InternalWriteMarker();
	}//end setUp()

	/**
	 * A listener for a user with the given active administratie.
	 *
	 * @param string|null $activeId The user's active administratie.
	 * @param bool        $signedIn Whether a user is signed in.
	 *
	 * @return ActiveAdministrationStampListener
	 */
	private function listener(?string $activeId, bool $signedIn = true): ActiveAdministrationStampListener {
		$administrations = $this->createMock(AdministrationService::class);
		$administrations->method('getActiveAdministrationId')->willReturnCallback(
			static fn (string $uid): ?string => $uid === 'hr.adviser' ? $activeId : null
		);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('hr.adviser');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);

		$registerMapper = new class {
			/**
			 * A register by id.
			 *
			 * @param string $id The id.
			 *
			 * @return object
			 */
			public function find(string $id): object {
				$slugs = ['5' => 'humaniq', '6' => 'pipelinq'];
				if (isset($slugs[$id]) === false) {
					throw new \RuntimeException('no register ' . $id);
				}

				return new class($slugs[$id]) {
					/**
					 * A register with a slug.
					 *
					 * @param string $slug The slug.
					 */
					public function __construct(private string $slug) {
					}

					/**
					 * The slug.
					 *
					 * @return string
					 */
					public function getSlug(): string {
						return $this->slug;
					}
				};
			}
		};

		$schemaMapper = new class {
			/**
			 * How often a schema was read.
			 *
			 * @var int
			 */
			public int $reads = 0;

			/**
			 * A schema by id.
			 *
			 * @param string $id The id.
			 *
			 * @return object
			 */
			public function find(string $id): object {
				++$this->reads;
				$properties = [
					'12' => ['lastName' => ['type' => 'string'], 'administrationId' => ['type' => ['string', 'null']]],
					'13' => ['name' => ['type' => 'string']],
				];
				if (isset($properties[$id]) === false) {
					throw new \RuntimeException('no schema ' . $id);
				}

				return new class($properties[$id]) {
					/**
					 * A schema with properties.
					 *
					 * @param array<string, mixed> $properties The properties.
					 */
					public function __construct(private array $properties) {
					}

					/**
					 * The properties.
					 *
					 * @return array<string, mixed>
					 */
					public function getProperties(): array {
						return $this->properties;
					}
				};
			}
		};

		$container = new FakeContainer(
			[
				'OCA\OpenRegister\Db\RegisterMapper' => $registerMapper,
				'OCA\OpenRegister\Db\SchemaMapper'   => $schemaMapper,
			]
		);

		return new ActiveAdministrationStampListener($administrations, $settings, $this->marker, $session, $container);
	}//end listener()

	/**
	 * A new record.
	 *
	 * @param array<string, mixed> $data     The payload.
	 * @param string               $schema   The schema id.
	 * @param string               $register The register id.
	 *
	 * @return ObjectCreatingEvent
	 */
	private function creating(array $data, string $schema = self::SCOPED, string $register = self::OWN_REGISTER): ObjectCreatingEvent {
		$entity = new ObjectEntity();
		$entity->setRegister($register);
		$entity->setSchema($schema);
		$entity->setObject($data);
		return new ObjectCreatingEvent($entity);
	}//end creating()

	/**
	 * An HR adviser adds an employee from the create dialog: it lands in
	 * the active administratie, so the scoped list shows it.
	 *
	 * @return void
	 */
	public function testANewScopedRecordGetsTheActiveAdministratie(): void {
		$event = $this->creating(['lastName' => 'Visser']);

		$this->listener('ADM-001')->handle($event);

		self::assertSame(['administrationId' => 'ADM-001'], $event->getModifiedData());
	}//end testANewScopedRecordGetsTheActiveAdministratie()

	/**
	 * Another listener's earlier changes are kept.
	 *
	 * @return void
	 */
	public function testEarlierChangesAreKept(): void {
		$event = $this->creating(['lastName' => 'Visser']);
		$event->setModifiedData(['userId' => 'a.visser']);

		$this->listener('ADM-001')->handle($event);

		self::assertSame(['userId' => 'a.visser', 'administrationId' => 'ADM-001'], $event->getModifiedData());
	}//end testEarlierChangesAreKept()

	/**
	 * A record that names its own administratie keeps it, also when an
	 * earlier listener derived it.
	 *
	 * @return void
	 */
	public function testAnOwnOrDerivedAdministratieWins(): void {
		$own = $this->creating(['lastName' => 'Visser', 'administrationId' => 'ADM-002']);
		$this->listener('ADM-001')->handle($own);
		self::assertSame([], $own->getModifiedData());

		$derived = $this->creating(['lastName' => 'Visser']);
		$derived->setModifiedData(['administrationId' => 'ADM-003']);
		$this->listener('ADM-001')->handle($derived);
		self::assertSame(['administrationId' => 'ADM-003'], $derived->getModifiedData());
	}//end testAnOwnOrDerivedAdministratieWins()

	/**
	 * No active selection, no user, a schema without the field, another
	 * app's register or an unknown register: nothing is stamped.
	 *
	 * @return void
	 */
	public function testNothingIsStampedOutsideTheScope(): void {
		$cases = [
			'no selection'  => [$this->listener(null), $this->creating(['lastName' => 'Visser'])],
			'no user'       => [$this->listener('ADM-001', false), $this->creating(['lastName' => 'Visser'])],
			'unscoped'      => [$this->listener('ADM-001'), $this->creating(['name' => 'x'], self::UNSCOPED)],
			'other app'     => [$this->listener('ADM-001'), $this->creating(['lastName' => 'Visser'], self::SCOPED, self::OTHER_REGISTER)],
			'unknown reg'   => [$this->listener('ADM-001'), $this->creating(['lastName' => 'Visser'], self::SCOPED, '99')],
			'unknown schema' => [$this->listener('ADM-001'), $this->creating(['lastName' => 'Visser'], '99')],
			'no register'   => [$this->listener('ADM-001'), $this->creating(['lastName' => 'Visser'], self::SCOPED, '')],
		];

		foreach ($cases as $name => [$listener, $event]) {
			$listener->handle($event);
			self::assertSame([], $event->getModifiedData(), $name);
		}
	}//end testNothingIsStampedOutsideTheScope()

	/**
	 * The register may be named by its slug.
	 *
	 * @return void
	 */
	public function testTheRegisterMayBeASlug(): void {
		$event = $this->creating(['lastName' => 'Visser'], self::SCOPED, 'humaniq');

		$this->listener('ADM-001')->handle($event);

		self::assertSame(['administrationId' => 'ADM-001'], $event->getModifiedData());
	}//end testTheRegisterMayBeASlug()

	/**
	 * Internal writes and shipped imports keep their own scope.
	 *
	 * @return void
	 */
	public function testInternalAndImportWritesAreLeftAlone(): void {
		$listener = $this->listener('ADM-001');

		$internal = $this->creating(['lastName' => 'Visser']);
		$this->marker->runInternal(fn () => $listener->handle($internal));
		self::assertSame([], $internal->getModifiedData());

		$import = $this->creating(['lastName' => 'Visser']);
		$this->marker->runShippedImport(fn () => $listener->handle($import));
		self::assertSame([], $import->getModifiedData());
	}//end testInternalAndImportWritesAreLeftAlone()

	/**
	 * An update is not a create: a record moved out of the selection is not
	 * pulled back.
	 *
	 * @return void
	 */
	public function testAnUpdateIsLeftAlone(): void {
		$old = new ObjectEntity();
		$old->setRegister(self::OWN_REGISTER);
		$old->setSchema(self::SCOPED);
		$old->setObject(['lastName' => 'Visser']);
		$new = clone $old;
		$event = new ObjectUpdatingEvent($new, $old);

		$this->listener('ADM-001')->handle($event);

		self::assertSame([], $event->getModifiedData());
	}//end testAnUpdateIsLeftAlone()

	/**
	 * The schema is read once per request.
	 *
	 * @return void
	 */
	public function testTheSchemaIsReadOnce(): void {
		$listener = $this->listener('ADM-001');
		$listener->handle($this->creating(['lastName' => 'A']));
		$listener->handle($this->creating(['lastName' => 'B']));

		$reflection = new \ReflectionProperty($listener, 'container');
		$mapper = $reflection->getValue($listener)->get('OCA\OpenRegister\Db\SchemaMapper');
		self::assertSame(1, $mapper->reads);
	}//end testTheSchemaIsReadOnce()

}//end class
