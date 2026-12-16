<?php
namespace plant;

class Plant_0_1betaApi extends \ModuleApi {

	public string $scopeName = 'production';
	public string $scopeUsage = 'library';

	public function __construct() {

		$this->list(
			'plantList',
			get:
				fn($data) => $this->getNewModel($data)
					->whereStructure($data->eStructure)
		);

		$this->create('plant');
		$this->read('plant/{id}');
		$this->update('plant/{id}');
		$this->delete('plant/{id}');


		/**
		 * La vignette de la culture se dépose en base64 dans le corps, sur sa propre route : la mettre dans
		 * le corps de plant/{id} mêlerait treize mégaoctets d'image aux quelques kilooctets des
		 * autres champs, et l'API n'ouvrant pas de transaction, une image posée avant un build qui
		 * échoue resterait en place derrière une réponse 400.
		 *
		 * Poser et remplacer sont le même geste, d'où PUT et non POST. Créer une vignette à la
		 * création de la culture n'a pas de sens : la fiche doit exister pour la porter.
		 *
		 * Changer la vignette modifie l'espèce, d'où `Plant::canUpdate()`, qui revient à gérer la structure. Le
		 * défaut des routes posées à la main, `canWrite()`, n'est pas écrit par le module : l'écran l'emploie pour
		 * ouvrir la fiche à toute l'équipe (`plant.p.php`).
		 */
		$this->requestPut('plant/{id}/vignette', [], function(\ApiData $data) {

			if($data->e->acceptUpdate() === FALSE) {
				throw new \ApiException('Can not update', 'accept_update', 412, []);
			}

			$content = $data->body['content'] ?? NULL;

			if(is_string($content) === FALSE or $content === '') {
				throw new \ApiException('Missing content', 'missing_content', 400);
			}

			\media\ApiLib::put('plant-vignette', $data->e, $content);

			$data->pushObject(NULL, $this->getById($data));

		}, validate: ['canUpdate']);

		$this->requestDelete('plant/{id}/vignette', [], function(\ApiData $data) {

			if($data->e->acceptUpdate() === FALSE) {
				throw new \ApiException('Can not update', 'accept_update', 412, []);
			}

			\media\ApiLib::delete('plant-vignette', $data->e);

			$data->pushObject(NULL, $this->getById($data));

		}, validate: ['canUpdate']);

		/**
		 * Ce que la bibliothèque de cultures montre de l'espèce, celle de la page `/ferme/{id}/bibliotheque/{plant}`
		 * (`production/plant/page/community.p.php`) en vue simplifiée : `CommunityLib::getCropPlanForApi()`. L'espèce
		 * est celle de la structure, et la bibliothèque parle de l'espèce du référentiel dont elle est la copie.
		 *
		 * Les refus suivent ceux de la page : la gestion de la structure d'abord, que l'écran juge avant le consentement
		 * (`assertIntelligenceVegetable()`), pour qu'un membre qui ne gère pas n'apprenne pas si sa structure consent ;
		 * puis le consentement et les légumes, sans lesquels la page ne calcule rien (`acceptIntelligenceCropPlan()`) ;
		 * puis l'espèce, que la bibliothèque ne sert que si elle est un légume annuel du référentiel.
		 */
		$this->requestGet('plant/{id}/community', [
			'?mode' => new \FilterValidator(['enum', [\series\Series::OPEN_FIELD, \series\Series::GREENHOUSE]]),
			'?climate' => new \FilterValidator(['enum', [PlantSetting::COMMUNITY_CLIMATE_ALL, ...\aggregate\CultivationSetting::CLIMATES]]),
			'?altitude' => new \FilterValidator(['enum', array_keys(\aggregate\CultivationSetting::ALTITUDES)]),
			'?action' => new \FilterValidator(['enum', [\series\Cultivation::PLANTING, \series\Cultivation::SOWING]]),
			'?bedWidth' => new \FilterValidator(['int32', 'min' => 0]),
		], function(\ApiData $data) {

			$data->validateManage();

			$fw = new \FailWatch();

			if($data->eStructure->acceptIntelligenceCropPlan() === FALSE) {
				Plant::fail('communityClosed');
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$ePlantReference = CommunityLib::getPlantServedByStructure($data->e);

			if($ePlantReference->empty()) {
				Plant::fail('communityNotServed');
			}

			$fw->validate(onKo: fn(\FailWatch $fw) => throw new \ResourceApiException($fw));

			$input = [];

			foreach(['mode', 'climate', 'altitude', 'action', 'bedWidth'] as $filter) {
				$input[$filter] = $data->get('?'.$filter);
			}

			$cropPlan = CommunityLib::getCropPlanForApi($data->eStructure, $ePlantReference, $input);

			$data->push('plant', ['id' => $data->e['id'], 'name' => $data->e['name']]);

			foreach($cropPlan as $key => $value) {
				$data->push($key, $value);
			}

		});

		$this->element(
			'plant\Plant',
			fn() => ['id', 'fqn', 'name', 'cycle', 'color', 'family', 'reference', 'vignette', 'plantsSafetyMargin', 'seedsSafetyMargin', 'status'],
			[
				'vignette' => fn(\ApiData $data, Plant $e) => new \media\PlantVignetteUi()->getUrlByHash($e['vignette'], 'm')
			]
		);

	}

	public function getNewModel(\ApiData $data): PlantModel {

		return new PlantModel()->whereStructure($data->eStructure);

	}

	public function getNewElement(\ApiData $data): Plant {

		return new Plant([
			'structure' => $data->eStructure
		]);

	}

}
?>
