<?php

namespace App\Command;

use App\Service\AnonymisationService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Tâche planifiée quotidienne (RG13) : anonymise les apprenants inactifs depuis 3 ans
 * et traite les demandes d'effacement ouvertes (RG06).
 * Exemple cron : 0 3 * * * php bin/console app:rgpd:purge
 */
#[AsCommand(name: 'app:rgpd:purge', description: 'Anonymise les comptes inactifs depuis 3 ans et traite les demandes d\'effacement (RG06/RG13)')]
final class RgpdPurgeCommand extends Command
{
    public function __construct(private readonly AnonymisationService $anonymisation)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Liste les comptes concernés sans rien modifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $inactifs = $this->anonymisation->inactifs();

        $io->section(sprintf('%d compte(s) inactif(s) depuis plus de 3 ans', \count($inactifs)));
        foreach ($inactifs as $u) {
            $io->writeln(sprintf(' - #%d (dernière connexion : %s)', $u->getId(), $u->getDateDerniereConnexion()?->format('d/m/Y') ?? 'jamais'));
        }

        if ($input->getOption('dry-run')) {
            $io->note('Mode simulation : aucune modification.');

            return Command::SUCCESS;
        }

        foreach ($inactifs as $u) {
            $this->anonymisation->anonymiser($u, 'inactivite_3_ans');
        }
        $demandes = $this->anonymisation->traiterDemandesEffacement();

        $io->success(sprintf('%d compte(s) anonymisé(s) pour inactivité, %d demande(s) d\'effacement traitée(s).', \count($inactifs), \count($demandes)));

        return Command::SUCCESS;
    }
}
