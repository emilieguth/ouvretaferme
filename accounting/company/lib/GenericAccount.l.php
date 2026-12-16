<?php
namespace company;

class GenericAccountLib extends GenericAccountCrud {

	public static function deferred(string $planType): \Collection {

		$ePlan = PlanLib::getLastByType($planType);

		$callback = fn() => GenericAccount::model()
			->select(GenericAccount::getSelection() + [
				'vatAccount' => new GenericAccountModel()
					->select(['id', 'class', 'vatRate', 'description'])
					->delegateElement('class', propertyParent: 'vatClass'),
				]
			)
			->wherePlan($ePlan)
			->sort(['class' => SORT_ASC])
			->getCollection(index: 'class');

		$cGenericAccount = self::getCache($planType, $callback);

		return $cGenericAccount;

	}

	public static function askAll(string $planType): \Collection {

		return self::deferred($planType);

	}

	public static function askByClass(string $class): \company\GenericAccount {

		$cAccount = self::deferred(\company\CompanySetting::DEFAULT_PLAN);

		return $cAccount[$class] ?? new GenericAccount();

	}

	public static function getAll(?\Search $search = new \Search(), string $query = ''): \Collection {

		return self::applySearch($search, $query)
			->select(
				GenericAccount::getSelection() +
				($search->get('withVat') ? [
					'vatAccount?' => fn($e) => GenericAccount::delegate($e, 'vatClass'),
				] : [])
			)
			->sort(['class' => SORT_ASC])
			->getCollection(NULL, NULL, 'class');

	}

	private static function applySearch(\Search $search, string $query = ''): GenericAccountModel {

		if($query !== '') {

			$query = first(explode(' ', $query));

			// Recherche par numéro de compte
			if($query === (string)(int)($query)) {

				GenericAccount::model()->whereClass('LIKE', $query.'%');

			// Recherche textuelle
			} else {

				GenericAccount::model()->or(
					fn() => $this->whereClass('LIKE', '%'.$query.'%'),
					fn() => $this->whereDescription('LIKE', '%'.$query.'%')
				);

				$keywords = [];

				$query = trim(preg_replace('/[+\-><\(\)~*\"@%]+/', ' ', $query));

				$words = array_filter(preg_split('/\s+/', $query));
				if(count($words) > 0) {

					foreach($words as $word) {
						$keywords[] = '*'.$word.'*';
					}

					$match = 'MATCH(description) AGAINST ('.GenericAccount::model()->format(implode(' ', $keywords)).' IN BOOLEAN MODE)';

					GenericAccount::model()->where($match.' > 0');
				}
			}
		}

		if($search->has('plan')) {
			$ePlan = PlanLib::getLastByType($search->get('plan'));
			GenericAccount::model()->wherePlan($ePlan);
		}

		if($search->has('classPrefixes') and $search->get('classPrefixes')) {
			GenericAccount::model()->or(...array_map(
				fn(string $classPrefix) => fn() => $this->whereClass('LIKE', $classPrefix.'%'),
				array_values($search->get('classPrefixes'))
			));
		}

		return GenericAccount::model()
			->whereClass('LIKE', '%'.$search->get('stock').'%', if: $search->has('stock') and $search->get('stock')->notEmpty())
			->whereClass('LIKE', $search->get('classPrefix').'%', if: $search->get('classPrefix'))
			->whereClass('IN', fn() => $search->get('class'), if: $search->has('class') and is_array($search->get('class')))
			->whereStatus('=', $search->get('status'), if: $search->get('status'))
			->whereDescription('LIKE', '%'.$search->get('description').'%', if: $search->get('description'))
			->whereVisible(TRUE, if: $search->get('visible') === TRUE)
			->where('vatClass IS NOT NULL', if: $search->get('vatFilter') === TRUE)
		;

	}

}
?>
