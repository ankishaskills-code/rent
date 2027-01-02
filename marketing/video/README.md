# Feature promo video (Hindi, 1080x1920, 42s) with Hindi voiceover (ElevenLabs, voice "Rinku")

`rentmyghar-features-hi.mp4` — vertical video for Reels / Shorts / WhatsApp Status / Facebook.
Voiceover: src/vo.mp3 (starts at 0.4s). Add soft background music in the app when posting.

Rebuild: `cd src && node rec.js && ffmpeg -framerate 30 -i f/%04d.jpg -i vo.mp3 -filter_complex "[1:a]adelay=400|400,apad,loudnorm=I=-14:TP=-1.5,aformat=channel_layouts=stereo[a]" -map 0:v -map "[a]" -t 42 -c:v libx264 -crf 20 -pix_fmt yuv420p -c:a aac -movflags +faststart ../rentmyghar-features-hi.mp4`
(`home.png`, `roommates.png` are screenshots of the live site.)
