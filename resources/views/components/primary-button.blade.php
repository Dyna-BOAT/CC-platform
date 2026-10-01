<button {{ $attributes->merge(['type' => 'submit', 'class' => 'auth-primary-btn inline-flex items-center px-4 py-2 border-outline rounded-md font-semibold text-xs uppercase tracking-widest focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150']) }}>
    {{ $slot }}
</button>
<style>
    .auth-primary-btn {
        background-color: #123a5f;
        color: #fff;
    }
    .auth-primary-btn:hover,
    .auth-primary-btn:focus {
        background-color: #1a4d78;
        color: #fff;
    }
    .auth-primary-btn:active {
        background-color: #0c2744;
        color: #fff;
    }
</style>
