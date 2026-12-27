@props(['target'])
@if ($target->isLab())
    <span class="whitespace-nowrap">Profil lab</span>
@elseif ($target->lab_mode)
    <span class="whitespace-nowrap text-high">Lab, mode lab nonaktif</span>
@elseif ($target->isOwnershipVerified())
    <span class="whitespace-nowrap">Terverifikasi ({{ $target->verification_method === 'dns' ? 'DNS' : 'berkas' }})</span>
@else
    <span class="whitespace-nowrap text-high">{{ $target->verified_at ? 'Verifikasi kedaluwarsa' : 'Belum diverifikasi' }}</span>
@endif
