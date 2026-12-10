# Cachái

Site para praticar espanhol, feito para quem fala português.

- **Cartas** com repetição espaçada e sem limite diário
- **Provas** de múltipla escolha, digitação e completar a frase
- **Escrita** com correção e explicação dos erros
- **Conversa** com cenários do dia a dia, em que a IA faz o outro papel
- **Falsos amigos** entre português e espanhol
- **Progresso**, plano diário e backup em arquivo

## Como usar

Abra a página e use as cartas e as provas direto, sem conta. Para a correção de textos e as conversas, vá em **Ajustes** e cole uma chave de API gratuita (por exemplo, da Groq ou do Google AI Studio). A chave e o seu progresso ficam só no seu navegador.

## Detalhes

É um único arquivo, `index.html`, sem dependências além da fonte do Google Fonts. Os textos e as conversas vão para o provedor de IA que você escolher.

## Servidor próprio (opcional, sem colar chave em cada aparelho)

Se o site estiver numa hospedagem com PHP (por exemplo, a Hostinger), o arquivo `api.php` guarda a chave da IA no servidor e o site passa a funcionar sem pedir chave.

1. Coloque o site numa pasta, por exemplo `public_html/cachai`.
2. Duas pastas acima de `public_html`, crie `cachai-config.php` a partir de `cachai-config.example.php` e coloque a chave da Groq. Esse arquivo nunca vai para o GitHub.
3. Abra o site: em Ajustes, o provedor "Servidor deste site" já vem selecionado.

O `api.php` só aceita pedidos vindos do próprio endereço do site, limita pedidos por minuto (por IP) e por dia, e aceita uma senha opcional (`passphrase` no arquivo de configuração).
