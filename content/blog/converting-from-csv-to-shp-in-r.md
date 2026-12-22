---
title: Converting From CSV to SHP in R.
date: '2022-08-03'
excerpt: As I was going through a tutorial on doing geospatial data analysis in R, I came across a situation where I had collected my own data, and I needed to convert the CSV file into a SHP file.
slug: converting-from-csv-to-shp-in-r
---

![From larva to adult. Photographs by Eric Gitonga](/assets/blog/converting-from-csv-to-shp-in-r/img-01.jpg)

*From larva to adult. Photographs by Eric Gitonga*

As I was going through a tutorial on doing geospatial data analysis in R, I came across a situation where I had collected my own data, and I needed to convert the CSV file into a SHP file. In this brief post, I share the solution I found.

First install the needed libraries if they are not yet on your system.

###### `install.packages(c("tidyverse", "sf"))`

Next, load the libraries.

###### `library(tidyverse)`

###### `library(sf)`

Now read in the CSV file into a dataframe.

###### `geodata <- read_csv("data/geodata.csv")`

Next, examine it to see what it looks like.

###### `geodata`

![](/assets/blog/converting-from-csv-to-shp-in-r/img-02.png)

To convert the dataframe, use the [Simple Features](https://cran.r-project.org/web/packages/sf/vignettes/sf1.html) library

###### `geodata_sf <- st_as_sf(geodata, coords = c("longitude", "latitude"), crs = 4326)`

The arguments used are:

- geodata - the dataframe in question
- coords - the names of the columns with the latitude and longitude values
- crs - the coordinate reference system to be assigned to the output

Examine the data to see what it now looks like.

###### `geodata_sf`

![](/assets/blog/converting-from-csv-to-shp-in-r/img-03.png)

The two columns `latitude` and `longitude` have been combined into a single `geometry` column that has points.

Finally, write this spatial dataframe to an R data object file.

###### `write_rds(geodata_sf, "data/geodata.rds")`

In future, we can now just read in this file as needed.

###### `new_geodata <- read_rds("data/geodata.rds")`

###### `new_geodata`

![](/assets/blog/converting-from-csv-to-shp-in-r/img-04.png)

And that's how you convert a CSV file into a SHP file in R.

The code and data file are in my [Code Snippets repo](https://github.com/ericgitonga/code-snippets/tree/main/r).
