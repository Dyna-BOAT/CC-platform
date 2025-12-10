<x-app-layout>
    @if($slot) 
        {{ $slot }}
    @endif
    <x-users :users="$users" :roles="$roles" />
</x-app-layout>