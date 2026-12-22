---
title: Command Line Interface Photographs Conversion
date: '2018-06-28'
excerpt: There is something magical about working on the command line.
slug: command-line-interface-photographs-conversion
---

![GUI or CLI? by Eric Gitonga](/assets/blog/command-line-interface-photographs-conversion/img-01.jpg)

*GUI or CLI? by Eric Gitonga*

There is something magical about working on the command line. Sure, many find it super esoteric and arcane, but I love it. The world of Windows had really spoiled me big time, getting me used to the GUI for everything. Sure, there’s the command prompt, and for those that want more power, the aptly named PowerShell, but that still did not move me. After switching to Linux, I am reacquainting myself with the command-line interface (CLI), and I find my love for it growing more and more.

In my regular photography duties, I realized I needed to generate thumbnails of images for a certain project. I am still exploring the ins and outs of digiKam, RawTherapee, and GIMP, but something in me kept telling me that for this particular task, a CLI tool was better suited. So off I went searching. I had heard of and used ImageMagick before, but initial searching led me to GraphicsMagick, which I decided to try out.

After installing it, I ran GraphicsMagick as shown below to see what options it had.

```bash
sudo apt install graphicsmagick
gm help
```

![](/assets/blog/command-line-interface-photographs-conversion/img-02.png)

Among the options, the one that was of interest to me was the `convert` option. On searching for help about it from the man page, I found an example that fit my needs. The full command I needed was

```bash
gm convert -size 85x85 "infile.jpg" -resize 85x85 +profile "*" "outfile.jpg"
```

On testing it with an image, it worked just fine, giving me the output I expected.

Next up was trying to figure out how to apply this command to an entire directory of images. I went googling around for instructions on how to do that. After a bit of searching, I came across a listing that I modified to suit my specific needs as shown below:

```
for i in *.jpg;
 do filename=${i%.*}
 gm convert -size 85x85 "$filename.jpg" -resize 85x85 +profile "*" "$#filename.jpg"
done
```

I saved this to a file `gmthumbs` (since what I wanted to do was to convert full-size images to thumbnails) and used

```
chmod 777 gmthumbs
```

to make it executable.

I ran the command `./gmthumbs` in a test directory I had set up with a number of images.

![](/assets/blog/command-line-interface-photographs-conversion/img-03.png)

I didn’t get the results I expected, since the command overwrote the file (`0filename.jpg`) each time it ran, thus only the last file’s conversion would be saved.

![](/assets/blog/command-line-interface-photographs-conversion/img-04.png)

I played around with the output variable name, having just the pound sign in the output file name, adding the dollar sign to it, then, eventually, removing the pound sign but keeping the dollar sign. That last option, listed below, gave me the results I needed.

```
for i in *.jpg;
 do filename=${i%.*}
 gm convert -size 85x85 "$filename.jpg" -resize 85x85 +profile "*" "$filename.jpg"
done
```

My only problem now was the original files getting overwritten by the converted files. The screenshot below shows the new file sizes.

![](/assets/blog/command-line-interface-photographs-conversion/img-05.png)

What I needed the code to do was write the files to a new directory. I added the command to make an output directory and modified the output filename variable to have it moved to that new output folder as shown in the listing below

```
mkdir output;

for i in *.jpg;
 do filename=${i%.*}
 gm convert -size 85x85 "$filename.jpg" -resize 85x85 +profile "*" "output/$filename.jpg"
done
```

On running the command and then asking for a listing of files, I found that the original files were still intact, and a new directory `output` had been created.

![](/assets/blog/command-line-interface-photographs-conversion/img-06.png)

Going into that directory, I found the converted files in place.

![](/assets/blog/command-line-interface-photographs-conversion/img-07.png)

Success! Now I can create thumbnails of images in any folder quickly and easily using this nifty script.

Before I close, I want to point out `feh`, which is a command-line utility that I used to view the images. Running it as is without any options loads the images in a folder to a window that you can scroll through. Very handy for when I want to just view images I am working in from the command line without having to load a bulky GUI!

Now off to explore what other magical CLI tools I can incorporate into my workflow.

Resources:

ImageMagick: [https://www.imagemagick.org/script/index.php](https://www.imagemagick.org/script/index.php)

GraphicsMagick: [http://www.graphicsmagick.org/](http://www.graphicsmagick.org/)

Feh: [https://feh.finalrewind.org/](https://feh.finalrewind.org/)
