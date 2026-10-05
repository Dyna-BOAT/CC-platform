@if(($uiUnreadNotifications ?? 0) > 0)
    <span class="ui-notif-badge"><span class="ui-notif-word">Novih</span> {{ (int) $uiUnreadNotifications }}</span>
@endif
