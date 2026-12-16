<?php
namespace bank;

class AnnotationLib extends AnnotationCrud {

	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['text'];
	}

	public static function getPropertiesUpdate(?string $origin = NULL): array {
		return ['text'];
	}

	public static function delegateByCashflow(): AnnotationModel {

		return new AnnotationModel()
			->select(Annotation::getSelection())
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->delegateCollection('cashflow');

	}

	public static function getByCashflow(Cashflow $eCashflow): \Collection {

		return Annotation::model()
			->select(Annotation::getSelection())
			->whereCashflow($eCashflow)
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

	}

	// Les membres sont dans la base commune et les annotations dans celle de la structure : deux
	// requêtes, jamais une jointure.
	public static function attachRole(\Collection $cAnnotation): void {

		if($cAnnotation->empty()) {
			return;
		}

		$cMember = \structure\Member::model()
			->select([
				'user',
				'role' => ['name', 'admin'],
			])
			->whereStructure(\structure\Structure::getConnected())
			->whereUser('IN', $cAnnotation->getColumnCollection('createdBy'))
			->whereStatus(\structure\Member::IN)
			->getCollection(index: 'user');

		foreach($cAnnotation as $eAnnotation) {
			$eAnnotation['eRole'] = $cMember->offsetExists($eAnnotation['createdBy']['id']) ? $cMember[$eAnnotation['createdBy']['id']]['role'] : new \structure\Role();
		}

	}

	/**
	 * Toutes les annotations des opérations, de la plus ancienne à la plus récente, en une requête pour
	 * la page entière, et leur nombre, que le repère affiche.
	 */
	public static function attach(\Collection $cCashflow): void {

		if($cCashflow->empty()) {
			return;
		}

		$cAnnotation = Annotation::model()
			->select(Annotation::getSelection())
			->whereCashflow('IN', $cCashflow->getIds())
			->sort(['createdAt' => SORT_ASC, 'id' => SORT_ASC])
			->getCollection();

		self::attachRole($cAnnotation);

		$cashflows = [];

		foreach($cCashflow as $eCashflow) {
			$eCashflow['cAnnotation'] = new \Collection();
			$cashflows[$eCashflow['id']] = $eCashflow;
		}

		foreach($cAnnotation as $eAnnotation) {
			$cashflows[$eAnnotation['cashflow']['id']]['cAnnotation'][$eAnnotation['id']] = $eAnnotation;
		}

		foreach($cashflows as $eCashflow) {
			$eCashflow['nAnnotation'] = $eCashflow['cAnnotation']->count();
		}

	}

	public static function update(Annotation $e, array $properties): void {

		$eAnnotationOld = self::getById($e['id']);

		if(
			in_array('text', $properties) and
			$eAnnotationOld['text'] !== $e['text']
		) {

			$e['updatedAt'] = \Clock::datetime();
			$properties[] = 'updatedAt';

			\securing\LogLib::createByValues(\securing\LogSetting::EVENT_CASHFLOW_ANNOTATION_UPDATE, $eAnnotationOld);

		}

		parent::update($e, $properties);

	}

	public static function deleteByCashflow(\Collection $cCashflow): void {

		if($cCashflow->empty()) {
			return;
		}

		$cAnnotation = Annotation::model()
			->select('id')
			->whereCashflow('IN', $cCashflow->getIds())
			->getCollection();

		foreach($cAnnotation as $eAnnotation) {
			self::delete($eAnnotation);
		}

	}

}
?>
