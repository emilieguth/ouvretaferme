<?php
namespace planning;

/**
 * Le pense-bête du planning : un rappel par ligne, avec sa semaine, son jour éventuel et son état.
 *
 * La liste rend les rappels tels qu'ils sont en base, pas ce qu'une semaine montre à l'écran : un rappel
 * resté à faire sans jour n'y est pas recopié dans les semaines qui suivent la sienne, où l'écran le montre
 * jusqu'à sa coche (`ReminderLib::getForWeek()`) ; un rappel daté reste dans sa semaine. L'appelant qui veut ce
 * qu'une semaine en cours ou à venir montre lit les rappels de la semaine, et ceux à faire et sans jour des
 * précédentes.
 *
 * Un jour envoyé sans sa semaine emporte la sienne : une création reçoit la semaine de `date`, une
 * modification qui change de jour déplace le rappel dans la semaine de ce jour (`Reminder::properties()`).
 *
 * Cocher n'est pas modifier : `status`, `doneAt` et `doneBy` ne se construisent pas, ils se posent
 * ensemble par les routes `check` et `uncheck`, comme les cases de l'écran. La coche est signée du
 * compte d'API sous une clé, de la personne du jeton sous une application autorisée par OAuth.
 */
class Reminder_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'tasks';

	public function __construct() {

		$this->list(
			'reminderList',
			[
				'?week' => Reminder::getValidator('week'),
				'?status' => Reminder::getValidator('status')
			]
		);

		// Une semaine postée se construit avant le jour, qui se juge contre elle. Sans elle, le jour donne la
		// sienne (`Reminder::properties()`) : elle n'est donc pas dans la liste que le corps doit porter.
		$this->create('reminder', function(\ApiData $data, array $properties) {

			if(array_key_exists('week', $data->body)) {
				array_unshift($properties, 'week');
			}

			$l = new \PropertyList('create', 'api');

			$fw = new \FailWatch();
			$body = $this->convertProperties($data, $properties, $l);
			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$data->e->build($properties, $body, $l);

		});

		$this->read('reminder/{id}');
		$this->update('reminder/{id}');
		$this->delete('reminder/{id}');

		$this->requestPatch('reminder/{id}/check', [], function(\ApiData $data) {

			if($data->e->acceptCheck() === FALSE) {
				throw new \ApiException('Reminder is already checked', 'accept_check', 412);
			}

			ReminderLib::check($data->e);

			$data->pushObject(NULL, $this->getById($data));

		});

		$this->requestPatch('reminder/{id}/uncheck', [], function(\ApiData $data) {

			if($data->e->acceptUncheck() === FALSE) {
				throw new \ApiException('Reminder is not checked', 'accept_uncheck', 412);
			}

			ReminderLib::uncheck($data->e);

			$data->pushObject(NULL, $this->getById($data));

		});

		$this->element(
			'planning\Reminder',
			fn() => [
				'id',
				'week', 'date', 'text',
				'status', 'doneAt', 'doneBy',
				'updatedAt'
			]
		);

	}

	public function getList(\ApiData $data): ReminderModel {

		return $this->getNewModel($data)
			->whereWeek(fn() => $data->get('week'), if: $data->exists('week'))
			->whereStatus(fn() => $data->get('status'), if: $data->exists('status'));

	}

	public function getNewModel(\ApiData $data): ReminderModel {

		return new \planning\ReminderModel()
			->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Reminder {

		return new \planning\Reminder([
			'structure' => $data->eStructure
		]);

	}

	/** La création lit `week` hors de sa liste quand le corps la porte, et une modification la juge contre le jour. */
	#[\Override]
	public function getPropertiesBody(\ApiData $data): array {
		return ['week'];
	}

}
?>
