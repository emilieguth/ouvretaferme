<?php
namespace structure;

class BetaAmapLib extends BetaAmapCrud {

	// L'utilisateur est celui de la page et ne se poste jamais, sans quoi un compte candidaterait au
	// nom d'un autre et lui retirerait le bandeau
	public static function getPropertiesCreate(?string $origin = NULL): array {
		return ['amapName', 'tool', 'size', 'reactive', 'discord', 'discordName', 'expectations'];
	}

	// La candidature se réserve aux membres d'une ferme abonnée, gérée ou non (`Structure::acceptAmapApplication()`) :
	// groupes et AMAP n'y comptent pas, la bêta s'adresse à la ferme qui livre. `cStructure` garde toutes les fermes du
	// compte, pour que la page sache à laquelle proposer les offres.
	public static function getNew(\user\User $eUser): BetaAmap {

		$cStructure = StructureLib::getByUser($eUser, Structure::PRODUCER);

		return new BetaAmap([
			'user' => $eUser,
			'cStructure' => $cStructure,
			'cStructureSubscribed' => $cStructure->find(fn(Structure $eStructure) => $eStructure->acceptAmapApplication())
		]);

	}

	public static function getByUser(\user\User $eUser): BetaAmap {

		return BetaAmap::model()
			->select(BetaAmap::getSelection())
			->whereUser($eUser)
			->get();

	}

	public static function getAll(): \Collection {

		return BetaAmap::model()
			->select(BetaAmap::getSelection() + [
				'user' => ['firstName', 'lastName', 'email']
			])
			->sort([
				'id' => SORT_DESC
			])
			->getCollection();

	}

	public static function count(): int {
		return BetaAmap::model()->count();
	}

	public static function create(BetaAmap $e): void {

		try {
			BetaAmap::model()->insert($e);
		} catch(\DuplicateException) {
			BetaAmap::fail('user.duplicate');
		}

	}

}
?>
