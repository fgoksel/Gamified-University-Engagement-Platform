<script setup>
import MainNav from "./MainNav.vue";
import UserMenu from "./UserMenu.vue";
</script>

<template>
    <nav
        class="flex-1 overflow-y-auto px-3 py-4"
        :aria-label="$t('navigation.main_menu')"
    >
        <MainNav />
    </nav>

    <div class="border-t border-line p-3">
        <UserMenu />
    </div>
</template>
