<?php

namespace App\Service;

class ValidationInvitationCn
{
    public function messageErreur(\DateTimeInterface $dateConcours, \DateTimeInterface $maintenant, bool $expo, bool $conf): ?string
    {
        $date = \DateTimeImmutable::createFromInterface($dateConcours);
        $debutExpo = $date->setTime(9, 30);
        $debutConference = $date->setTime(15, 30);

        if ($maintenant > $debutExpo && $maintenant < $debutConference && !$expo) {
            return 'non inscrit';
        }

        if ($maintenant >= $debutConference && !$conf) {
            return 'Cette personne n’a pas de réservation pour la conférence.';
        }

        return null;
    }
}
