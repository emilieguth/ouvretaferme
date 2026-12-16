<?php
namespace projection;

class ProjectionLineLib extends ProjectionLineCrud {

	/** Les lignes saisies d'un prévisionnel, sur l'année, par ligne. */
	public static function getByProjection(Projection $eProjection): \Collection {

		return ProjectionLine::model()
			->select(ProjectionLine::getSelection())
			->whereProjection($eProjection)
			->whereMonth(0)
			->getCollection(index: 'line');

	}

	/** Les mois saisis d'un prévisionnel, [ligne => [1..12 => montant]], dans l'ordre de la période. */
	public static function getMonthsByProjection(Projection $eProjection): array {

		$cProjectionLineMonth = ProjectionLine::model()
			->select('line', 'month', 'amount')
			->whereProjection($eProjection)
			->whereMonth('>', 0)
			->sort(['month' => SORT_ASC])
			->getCollection();

		$months = [];

		foreach($cProjectionLineMonth as $eProjectionLineMonth) {
			$months[$eProjectionLineMonth['line']][$eProjectionLineMonth['month']] = $eProjectionLineMonth['amount'];
		}

		return $months;

	}

	/** Les mois saisis d'une ligne, relus sous verrou par qui va les réécrire ou les effacer. */
	private static function getMonthsForUpdate(Projection $eProjection, string $line): \Collection {

		return ProjectionLine::model()
			->select('id', 'month')
			->whereProjection($eProjection)
			->whereLine($line)
			->whereMonth('>', 0)
			->option('for-update')
			->getCollection(index: 'month');

	}

	/** La ligne de l'année, relue sous verrou avec ce qui décide si elle survit. */
	private static function getYearForUpdate(Projection $eProjection, string $line): ProjectionLine {

		return ProjectionLine::model()
			->select('id', 'amount', 'variationPercent', 'source', 'isSplitEqual', 'vatRate', 'comment')
			->whereProjection($eProjection)
			->whereLine($line)
			->whereMonth(0)
			->option('for-update')
			->get();

	}

	/**
	 * Enregistre une ligne construite sur les $properties postées, dans le prévisionnel qui naît s'il le
	 * faut. Une saisie de montant efface l'évolution et inversement, et l'une comme l'autre efface les mois
	 * d'une ligne saisie mois par mois (CL-42, CL-43). Une note seule ne s'enregistre que sur une ligne
	 * calculée (la page refuse la case vide d'une ligne saisie) : elle y laisse montant et évolution vides,
	 * et une ligne qui ne garde plus rien, ni note, ni choix de source, de découpage ou de taux, disparaît.
	 *
	 * Un taux de TVA est un choix, comme la source : il ne ressaisit pas la ligne. Égal au taux que la ligne
	 * aurait sans saisie, il revient à NULL et suit ensuite la référence.
	 *
	 * `computed` retient ce que valait le calcul au moment d'une saisie, la référence pour une évolution,
	 * la source retenue sinon. Il ne s'écrit qu'avec une saisie : un choix de source ou de découpage sur
	 * une ligne saisie ne la ressaisit pas, et « le calcul a changé » doit y survivre.
	 */
	public static function save(ProjectionLine $e, array $properties): void {

		$e->expects(['projection', 'line', 'calculated', 'reference', 'acceptPercent']);

		// Revérifié ici et non seulement à la construction : la référence se relit à chaque affichage
		if($e['variationPercent'] !== NULL and $e['acceptPercent'] === FALSE) {
			throw new \Exception('A variation needs a closed financial year of twelve months');
		}

		$commentOnly = ($properties === ['comment']);
		$vatRateOnly = ($properties === ['vatRate']);

		if($vatRateOnly) {

			$e->expects(['vatRateComputed']);

			if($e['vatRate'] !== NULL and round($e['vatRate'], 2) === round($e['vatRateComputed'], 2)) {
				$e['vatRate'] = NULL;
			}

		}
		$isEntry = (in_array('amount', $properties) or in_array('variationPercent', $properties));

		if($commentOnly) {

			$e['amount'] = NULL;
			$e['variationPercent'] = NULL;
			$properties = ['comment', 'amount', 'variationPercent'];

			if($e['comment'] === NULL and $e->exists() === FALSE) {
				return;
			}

		} else if($isEntry) {

			$properties = array_values(array_unique(array_merge($properties, ['amount', 'variationPercent', 'computed'])));
			$e['computed'] = ($e['variationPercent'] !== NULL) ? $e['reference'] : $e['calculated'];

		}

		$e['updatedAt'] = new \Sql('NOW()');

		ProjectionLine::model()->beginTransaction();

			$e['projection'] = ProjectionLib::getOrCreate($e['projection']);

			// Ce qui garde la ligne se relit sous verrou : un autre onglet a pu poser une source, un découpage ou
			// des mois depuis l'affichage, et c'est lui qui décide si la ligne survit à une note effacée
			$eProjectionLineSaved = self::getYearForUpdate($e['projection'], $e['line']);
			$cProjectionLineMonth = self::getMonthsForUpdate($e['projection'], $e['line']);

			if($isEntry) {
				self::deleteMonths($cProjectionLineMonth);
			}

			// Revenir au découpage par défaut sur une ligne qui ne portait que le choix inverse ne lui laisse rien
			$splitDefaultOnly = (
				$properties === ['isSplitEqual'] and
				$e['isSplitEqual'] === FALSE and
				(
					$eProjectionLineSaved->empty() or
					(
						$eProjectionLineSaved['amount'] === NULL and
						$eProjectionLineSaved['variationPercent'] === NULL and
						$eProjectionLineSaved['source'] === NULL and
						$eProjectionLineSaved['vatRate'] === NULL and
						$eProjectionLineSaved['comment'] === NULL and
						$cProjectionLineMonth->empty()
					)
				)
			);

			$commentErased = (
				$commentOnly and
				$e['comment'] === NULL and
				(
					$eProjectionLineSaved->empty() or
					($eProjectionLineSaved['source'] === NULL and $eProjectionLineSaved['isSplitEqual'] === FALSE and $eProjectionLineSaved['vatRate'] === NULL and $cProjectionLineMonth->empty())
				)
			);

			$vatRateErased = (
				$vatRateOnly and
				$e['vatRate'] === NULL and
				(
					$eProjectionLineSaved->empty() or
					(
						$eProjectionLineSaved['amount'] === NULL and
						$eProjectionLineSaved['variationPercent'] === NULL and
						$eProjectionLineSaved['source'] === NULL and
						$eProjectionLineSaved['isSplitEqual'] === FALSE and
						$eProjectionLineSaved['comment'] === NULL and
						$cProjectionLineMonth->empty()
					)
				)
			);

			if($splitDefaultOnly or $commentErased or $vatRateErased) {

				if($eProjectionLineSaved->notEmpty()) {
					self::delete($eProjectionLineSaved);
				}

			} else if($eProjectionLineSaved->empty()) {
				$e['month'] = 0;
				self::create($e);
			} else {
				$e['id'] = $eProjectionLineSaved['id'];
				self::update($e, array_merge($properties, ['updatedAt']));
			}

		ProjectionLine::model()->commit();

	}

	/**
	 * Enregistre une ligne mois par mois (R10) : la ligne de l'année garde la note et ce que valait le calcul,
	 * sans montant ni évolution (CL-43), et chacun des douze mois construits s'écrit sur sa ligne. Les mois
	 * saisis sont le découpage : un choix des parts égales ne leur survit pas.
	 *
	 * @param \Collection $cProjectionLineMonth Les douze mois construits par `build()`, indexés de 1 à 12
	 */
	public static function saveMonths(ProjectionLine $e, \Collection $cProjectionLineMonth): void {

		$e->expects(['projection', 'line', 'calculated']);

		$e->merge([
			'amount' => NULL,
			'variationPercent' => NULL,
			'computed' => $e['calculated'],
			'isSplitEqual' => FALSE,
			'updatedAt' => new \Sql('NOW()'),
		]);

		ProjectionLine::model()->beginTransaction();

			$e['projection'] = ProjectionLib::getOrCreate($e['projection']);

			$eProjectionLineSaved = self::getYearForUpdate($e['projection'], $e['line']);
			$cProjectionLineMonthSaved = self::getMonthsForUpdate($e['projection'], $e['line']);

			if($eProjectionLineSaved->empty()) {
				$e['month'] = 0;
				self::create($e);
			} else {
				$e['id'] = $eProjectionLineSaved['id'];
				self::update($e, ['amount', 'variationPercent', 'computed', 'isSplitEqual', 'comment', 'updatedAt']);
			}

			foreach($cProjectionLineMonth as $month => $eProjectionLineMonth) {

				$eProjectionLineMonth->merge([
					'projection' => $e['projection'],
					'line' => $e['line'],
					'month' => $month,
					'updatedAt' => new \Sql('NOW()'),
				]);

				if($cProjectionLineMonthSaved->offsetExists($month)) {
					$eProjectionLineMonth['id'] = $cProjectionLineMonthSaved[$month]['id'];
					self::update($eProjectionLineMonth, ['amount', 'updatedAt']);
				} else {
					self::create($eProjectionLineMonth);
				}

			}

		ProjectionLine::model()->commit();

	}

	/**
	 * Revenir au calcul : la saisie s'efface, mois compris, avec le choix du découpage (CL-45), et la ligne
	 * disparaît si elle ne portait rien d'autre. Un choix de source ou de taux et une note survivent à la
	 * saisie qu'ils accompagnaient.
	 */
	public static function reset(ProjectionLine $e): void {

		$e->expects(['id', 'projection', 'line']);

		ProjectionLine::model()->beginTransaction();

			// Relue sous verrou pour la même raison que dans save() : la note et la source affichées ont pu
			// changer dans un autre onglet, et ce sont elles qui gardent la ligne
			$eProjectionLineSaved = self::getYearForUpdate($e['projection'], $e['line']);

			if($eProjectionLineSaved->empty()) {
				ProjectionLine::model()->commit();
				return;
			}

			self::deleteMonths(self::getMonthsForUpdate($e['projection'], $e['line']));

			if($eProjectionLineSaved['source'] === NULL and $eProjectionLineSaved['vatRate'] === NULL and $eProjectionLineSaved['comment'] === NULL) {
				self::delete($eProjectionLineSaved);
			} else {

				$eProjectionLineSaved->merge([
					'amount' => NULL,
					'variationPercent' => NULL,
					'computed' => NULL,
					'isSplitEqual' => FALSE,
					'updatedAt' => new \Sql('NOW()'),
				]);

				self::update($eProjectionLineSaved, ['amount', 'variationPercent', 'computed', 'isSplitEqual', 'updatedAt']);

			}

		ProjectionLine::model()->commit();

	}

	private static function deleteMonths(\Collection $cProjectionLineMonth): void {

		foreach($cProjectionLineMonth as $eProjectionLineMonth) {
			self::delete($eProjectionLineMonth);
		}

	}

}
?>
