{{-- who it is, at the head of a window or a page: $p (Contact) --}}
<div class="mc-who"><b>{{ optional($p)->name }}</b> <span class="mc-mute">{{ \App\Utils\Registers::line($p, false) }}</span></div>
