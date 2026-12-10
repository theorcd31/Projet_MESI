<script setup lang="ts">
defineProps<{ forbidden?: boolean }>()
</script>

<template>
  <div class="card nf">
    <h1>{{ forbidden ? 'Accès refusé' : 'Page introuvable' }}</h1>
    <p v-if="forbidden">Votre profil ne permet pas d'accéder à cette page.</p>
    <p v-else>La page demandée n'existe pas ou a été déplacée.</p>
    <RouterLink to="/tableau-de-bord" class="btn">Retour au tableau de bord</RouterLink>
  </div>
</template>

<style scoped>
.nf {
  max-width: 560px;
}
</style>
