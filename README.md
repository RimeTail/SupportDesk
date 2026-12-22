# Support Desk for Paymenter

Adds a support button to Paymenter and copies tickets to a Discord channel, where staff can answer them.

Each ticket gets a message and a thread in the channel. The message has Reply, Close and Reopen buttons. Replies from Discord show up in the ticket, and replies from the admin area show up in Discord.

Only the Reply button sends something to the customer. Normal messages in the thread stay in Discord.

Tested on Paymenter 1.6.1 with the default theme. The support window is always dark, even when the site is in light mode, and its text is English only.

## Install

In your Paymenter folder:

```sh
git clone https://github.com/RimeTail/SupportDesk.git extensions/Others/SupportDesk
npm install
npm run build
```

If you use a custom theme, run `npm run build <theme>` and check that its CSS includes the extension views:

```css
@source "../../../extensions/**/*.blade.php";
```

Then open Admin > Extensions > Available Extensions > Ready to Install, install Support Desk and turn it on. The support button works right away. The queue worker has to be running for Discord.

## Connect Discord

1. Create an app in the [Discord developer portal](https://discord.com/developers/applications) and add its bot to your server.
2. Make a private staff channel. The bot needs View Channel, Send Messages, Embed Links, Create Public Threads, Send Messages in Threads and Manage Threads there. It also needs permission to mention the role, if you set one.
3. Fill in the bot token, public key, channel ID and staff list in the extension settings, then save.
4. In the developer portal, set Interactions Endpoint URL to `https://<your billing site>/discord/interactions`. Discord checks the address when you save, so do step 3 first.
   If the same bot also has slash commands of its own, leave that field empty. Discord then sends everything to the bot, and the bot forwards interactions whose `custom_id` starts with `ticket:` to this address as JSON and returns the answer to Discord. Sign each request with `X-Bot-Timestamp` (Unix seconds) and `X-Bot-Signature` (hex HMAC-SHA256 of timestamp plus body, keyed with the bot token).

The staff list has one person per line:

```
123456789012345678 staff@example.com
```

The email must belong to a Paymenter account that is allowed to update tickets. Anyone else who presses a button is refused.

## Put it on another website

Add the website to "Websites that can embed the support window", then load `https://<your billing site>/support-window` in an iframe. If that website has a Content-Security-Policy, allow your billing site in `frame-src`.

Both sites need to share a domain, like `example.com` and `billing.example.com`. Otherwise the browser won't send the login cookie and customers will look logged out.

## Privacy

Customer names, ticket subjects, messages and attachment names are sent to Discord. Email addresses and the files themselves are not, unless a customer types an address into a ticket. Everyone who can read the channel can read the tickets. Mention this in your privacy policy.

## Security

Requests to the Discord endpoint need a valid signature and must be less than five minutes old. The bot token is stored encrypted.

Found a security problem? Please use "Report a vulnerability" in the Security tab instead of opening an issue.

## License

MIT
