<script setup lang="ts">
// The document's language and direction follow the admin's locale, for screen readers, hyphenation and right-to-left scripts.
const { current, direction } = useVectorLocale()
useHead({ htmlAttrs: { lang: () => current.value, dir: () => direction.value } })
</script>

<template>
    <NuxtLayout>
        <NuxtPage />
    </NuxtLayout>
</template>
