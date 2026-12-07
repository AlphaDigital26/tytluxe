<x-filament-panels::page>
    <form wire:submit="save"
        wire:confirm="Save these switches? Any product set to LIVE will make real bookings paid from your TripJack wallet.">
        {{ $this->form }}

        <div class="mt-6 flex justify-end">
            <x-filament::button type="submit" icon="heroicon-o-check-circle">
                Save Switches
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
