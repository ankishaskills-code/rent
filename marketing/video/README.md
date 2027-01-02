# Feature promo video (Hindi, 1080x1920, 32s)

`rentmyghar-features-hi.mp4` — vertical video for Reels / Shorts / WhatsApp Status / Facebook.
Silent audio track: add music inside Instagram/Facebook/YouTube when posting.

Rebuild: `cd src && node rec.js && ffmpeg -framerate 30 -i f/%04d.jpg -f lavfi -i anullsrc=r=44100:cl=stereo -shortest -c:v libx264 -crf 20 -pix_fmt yuv420p -c:a aac -movflags +faststart ../rentmyghar-features-hi.mp4`
(`home.png`, `roommates.png` are screenshots of the live site.)
